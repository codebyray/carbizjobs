<?php

namespace App\Actions;

use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\CandidateProfile;
use App\Models\ContentDispute;
use App\Models\PortfolioProject;
use App\Models\ProfileReport;
use App\Models\SkillEndorsement;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReviewContentDispute
{
    public function __construct(private ModerateProfile $moderate) {}

    public function handle(User $actor, int $id, array $data): void
    {
        DB::transaction(function () use ($actor, $id, $data) {
            $query = ContentDispute::reviewableBy($actor);
            $profileId = (clone $query)->findOrFail($id)->candidate_profile_id;
            $profile = CandidateProfile::lockForUpdate()->findOrFail($profileId);
            $case = $query->lockForUpdate()->findOrFail($id);
            $decision = $data['decision'];
            if ($case->resolved_at || $case->version !== (int) $data['version'] || ($decision === 'waiting' && $case->status === 'waiting')) {
                throw ValidationException::withMessages(['version' => 'The case changed. Refresh and review the latest response.']);
            }

            if ($decision !== 'waiting') {
                $case->resolved_at = now();
                $case->resolved_by = $actor->id;
            }
            // Close this case before invoking the normal moderation guard, in the same transaction.
            $case->record($decision, $data['message']);
            if ($case->resolved_at) {
                if ($case->kind === 'endorsement') {
                    if ($decision === 'accepted') {
                        $this->removeEndorsement($case, $profile);
                    }
                } else {
                    $this->applyDecision($actor, $case, $profile, $data);
                }
            }

            AdminAuditEvent::begin($actor, $case, 'dispute-'.$decision)->finish('completed');
            NoticeCenter::send($case->requester, NoticeTopic::Disputes,
                $case->resolved_at ? 'Your case has been resolved' : 'Your case needs more information',
                'Sign in to read the review team’s response.', 'disputes.index', ['case' => $case->id], 'case-'.$case->id.'-'.$case->version, ['version' => $case->version]);
        }, 3);
    }

    private function removeEndorsement(ContentDispute $case, CandidateProfile $profile): void
    {
        $record = SkillEndorsement::forProfile($profile)->whereHas('contact', fn ($q) => $q->where('sender_id', $case->endorser_id))
            ->lockForUpdate()->find($case->skill_endorsement_id);
        if (! $record || $record->status !== 'endorsed') {
            throw ValidationException::withMessages(['decision' => 'This endorsement is no longer active. Close the case without action.']);
        }
        $record->status = 'removed';
        $record->visibility = 'private';
        $record->saveOrFail();

        // Never send the other party the statement or staff response.
        $candidate = $case->requester_id !== $profile->user_id;
        NoticeCenter::send($candidate ? $profile->user : $record->contact->sender, NoticeTopic::Endorsements,
            'Skill endorsement removed', 'An endorsement was removed after review.',
            $candidate ? 'candidate.endorsements.index' : 'employer.endorsements.index',
            context: ['id' => $record->id, 'status' => 'removed']);
    }

    private function applyDecision(User $actor, ContentDispute $case, CandidateProfile $profile, array $data): void
    {
        $report = ProfileReport::where('candidate_profile_id', $profile->id)->lockForUpdate()->find($case->profile_report_id);
        $item = $report?->portfolio_project_id
            ? PortfolioProject::where('user_id', $profile->user_id)->lockForUpdate()->find($report->portfolio_project_id)
            : $profile;
        if (! $report || $report->reviewed_at || $report->version !== (int) ($data['report_version'] ?? -1)
            || ($item?->revision ?? 0) !== (int) ($data['revision'] ?? -1)) {
            throw ValidationException::withMessages(['version' => 'The content or report changed. Refresh before deciding.']);
        }

        if ($case->kind === 'appeal') {
            if ($case->status !== 'accepted') {
                return;
            }
            $action = $report->hidden_at && $item ? 'restore' : 'close';
        } else {
            $action = $case->status === 'accepted' ? 'hide' : 'close';
        }
        $this->moderate->handle($actor, $report->id, $action, [
            'version' => $report->version, 'revision' => $item?->revision,
            'message' => $action === 'hide' ? 'Please remove the disputed work or explain your right to use it. You may appeal this hold.' : null,
            'note' => 'Dispute #'.$case->id.' · '.ContentDispute::STATUSES[$case->status],
        ]);
    }
}
