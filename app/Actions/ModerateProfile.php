<?php

namespace App\Actions;

use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\CandidateProfile;
use App\Models\PortfolioProject;
use App\Models\ProfileReport;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ModerateProfile
{
    public function handle(User $actor, int $id, string $action, array $data): ProfileReport
    {
        return DB::transaction(function () use ($actor, $id, $action, $data) {
            $candidate = $action === 'submit';
            $query = $candidate
                ? ProfileReport::whereHas('profile', fn ($q) => $q->where('user_id', $actor->id))
                : ProfileReport::reviewableBy($actor);
            // Serialize decisions across reports of the same profile, including separate photo reports.
            $profileId = (clone $query)->findOrFail($id)->candidate_profile_id;
            $profile = CandidateProfile::lockForUpdate()->findOrFail($profileId);
            $case = $query->lockForUpdate()->findOrFail($id);
            $case->setRelation('profile', $profile);
            if ($case->portfolio_project_id) {
                $case->setRelation('project', PortfolioProject::where('user_id', $profile->user_id)
                    ->lockForUpdate()->find($case->portfolio_project_id));
            }
            $item = $case->subject();
            if ($case->reviewed_at && $action === 'close') {
                return $case;
            }
            if ($case->reviewed_at || $case->version !== (int) ($data['version'] ?? 1)
                || ($action !== 'close' && ($item?->revision ?? 0) !== (int) $data['revision'])) {
                throw ValidationException::withMessages(['version' => 'This item or review changed. Refresh and check the latest version.']);
            }

            if (! $candidate && $case->activeDispute()->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['action' => 'Resolve the linked dispute first.']);
            }
            $wasPending = (bool) $case->requested_at;
            if ($candidate) {
                abort_unless($item && $wasPending && ! $case->submitted_at, 409);
                if ($case->instructions->revision === $item->revision && empty($data['message'])) {
                    throw ValidationException::withMessages(['message' => 'Save your changes or explain what you updated before submitting.']);
                }
                $case->submitted_at = now();
            } elseif (in_array($action, ['hide', 'request'], true)) {
                if (! $case->inspectable() || ($action === 'hide' && $case->hidden_at)) {
                    throw ValidationException::withMessages(['action' => 'This content is no longer available for that action.']);
                }
                $existing = ProfileReport::pending()->where('candidate_profile_id', $profileId)
                    ->where('portfolio_project_id', $case->portfolio_project_id)->whereKeyNot($id)->lockForUpdate()->first();
                if ($existing) {
                    throw ValidationException::withMessages(['action' => 'Use the active correction request on report #'.$existing->id.'.']);
                }
                if ($action === 'hide') {
                    $case->hidden_at = now();
                }
                $case->requested_at = now();
                $case->submitted_at = null;
            } else {
                if (($action === 'restore') !== (bool) ($case->hidden_at && $item)) {
                    throw ValidationException::withMessages(['action' => 'Use the current review to lift a hold before closing.']);
                }
                if (! empty($data['violation_confirmed'])) {
                    if (! $wasPending || ! $case->inspectable() || $item->revision !== (int) ($data['revision'] ?? 0) || blank($data['note'] ?? null)) {
                        throw ValidationException::withMessages(['violation_confirmed' => 'Review the current correction request and provide a staff note to confirm a violation.']);
                    }
                    $case->violation_confirmed = true;
                }
                $case->reviewed_at = now();
                $case->reviewed_by = $actor->id;
            }

            $case->version++;
            $case->saveOrFail();
            $case->events()->create([
                'actor_id' => $actor->id, 'action' => $action, 'revision' => $item?->revision,
                'message' => $data['message'] ?? null, 'note' => $data['note'] ?? null,
            ]);

            if ($candidate) {
                NoticeCenter::admins(NoticeTopic::ProfileReports, 'Corrections ready for review',
                    'A candidate has requested another review.', 'admin.profile-reports.index', ['report' => $id], except: [$actor->id, ...$case->disputes()->pluck('requester_id')]);
            } else {
                if ($case->violation_confirmed) {
                    AdminAuditEvent::begin($actor, $case, 'profile-violation')->finish('completed');
                }
                AdminAuditEvent::begin($actor, $case, match ($action) {
                    'hide' => 'profile-hidden', 'request' => 'profile-corrections',
                    'restore' => 'profile-restored', 'close' => 'profile-report-reviewed',
                })->finish('completed');
                if ($wasPending || $case->requested_at) {
                    $project = (bool) $case->portfolio_project_id;
                    NoticeCenter::send($profile->user, NoticeTopic::ContentModeration,
                        ($project ? 'Portfolio project' : 'Professional profile').match ($action) {
                            'hide' => ' temporarily hidden', 'request' => ' changes requested',
                            'restore' => ' hold lifted', 'close' => ' review completed',
                        },
                        $case->reviewed_at ? 'Your current privacy settings still apply.' : 'Sign in to review the requested corrections.',
                        $project ? 'candidate.portfolio.index' : 'candidate.profile.edit',
                        context: ['report' => $id, 'version' => $case->version]);
                }
            }

            return $case;
        }, 3);
    }
}
