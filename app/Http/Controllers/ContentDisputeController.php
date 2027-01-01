<?php

namespace App\Http\Controllers;

use App\Actions\ReviewContentDispute;
use App\Models\CandidateProfile;
use App\Models\ContentDispute;
use App\Models\ProfileReport;
use App\Models\SkillEndorsement;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ContentDisputeController
{
    public function index(Request $request): View
    {
        $staff = $request->routeIs('admin.disputes.*');
        $filters = $request->validate([
            'case' => 'nullable|integer|min:1',
            'kind' => ['nullable', Rule::in(array_keys(ContentDispute::KINDS))],
            'status' => 'nullable|in:active,waiting,resolved,all',
        ]);
        $route = $staff ? 'admin.disputes.index' : 'disputes.index';
        $query = $staff ? ContentDispute::reviewableBy($request->user())
            ->with(['report.project:id,user_id,revision,visibility', 'report.profile:id,user_id,revision,visibility',
                'endorsement:id,status,basis,contact_request_id,responded_at,skill_key,visibility', 'endorsement.contact.company:id,name',
                'endorsement.contact.profile' => fn ($q) => $q->shared()->select(['id', 'skills', 'specialties', 'career_stage', 'practical_skills'])])
            : ContentDispute::where('requester_id', $request->user()->id);
        $status = $filters['status'] ?? ($staff && ! isset($filters['case']) ? 'active' : 'all');
        $query->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->when($filters['case'] ?? null, fn ($q, $id) => $q->whereKey($id));
        match ($status) {
            'active' => $query->whereIn('status', ['open', 'replied']),
            'waiting' => $query->where('status', 'waiting'),
            'resolved' => $query->whereNotNull('resolved_at'),
            default => null,
        };
        $cases = ($staff && $status === 'active' ? $query->oldest('updated_at') : $query->latest('updated_at'))
            ->latest('id')->paginate(12)->withQueryString();

        return view('disputes', compact('cases', 'staff', 'filters', 'status', 'route'));
    }

    private function submission(Request $request): array
    {
        return $request->validate(['version' => 'required|integer|min:1', 'message' => 'required|string|min:15|max:2000']);
    }

    public function appeal(Request $request, int $report): RedirectResponse
    {
        $data = $this->submission($request);
        $case = DB::transaction(function () use ($request, $report, $data) {
            $profile = CandidateProfile::where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $source = ProfileReport::pending()->where('candidate_profile_id', $profile->id)->lockForUpdate()->findOrFail($report);
            if ($source->version !== (int) $data['version'] || ! $source->instructions || ! $source->subject()) {
                throw ValidationException::withMessages(['version' => 'This decision changed. Refresh and review the current instructions.']);
            }

            return ContentDispute::file($request->user(), $profile, 'appeal', 'appeal:'.$source->instructions->id,
                ($source->portfolio_project_id ? 'Portfolio project #'.$source->portfolio_project_id : 'Professional profile')
                .($source->hidden_at ? ' · Temporary hold' : ' · Changes requested'), $data['message'], $source);
        }, 3);

        return to_route('disputes.index', ['case' => $case->id])->with('notice', 'Appeal submitted for review.');
    }

    public function endorsement(Request $request, int $endorsement): RedirectResponse
    {
        $data = $request->validate(['message' => 'required|string|min:15|max:2000']);
        $case = DB::transaction(function () use ($request, $endorsement, $data) {
            $user = $request->user();
            $candidate = $user->can(['candidate-portal', 'profile.own.view', 'profile.own.update']);
            $employer = $user->can('employer-portal');
            abort_unless($candidate || $employer, 403);
            $source = SkillEndorsement::where('status', 'endorsed')->findOrFail($endorsement);
            $profile = CandidateProfile::lockForUpdate()->findOrFail($source->contact->candidate_profile_id);
            $row = SkillEndorsement::forProfile($profile)->where('status', 'endorsed')->lockForUpdate()->findOrFail($endorsement);
            abort_unless(($candidate && $profile->user_id === $user->id) || ($employer && $row->contact->sender_id === $user->id), 404);

            return ContentDispute::file($user, $profile, 'endorsement', 'endorsement:'.$row->id,
                'Endorsement #'.$row->id.' · '.SkillEndorsement::BASES[$row->basis], $data['message'], endorsement: $row);
        }, 3);

        return to_route('disputes.index', ['case' => $case->id])->with('notice', 'Endorsement dispute submitted.');
    }

    public function reply(Request $request, int $dispute): RedirectResponse
    {
        $data = $this->submission($request);
        DB::transaction(function () use ($request, $dispute, $data) {
            $case = ContentDispute::where('requester_id', $request->user()->id)->lockForUpdate()->findOrFail($dispute);
            if ($case->status !== 'waiting' || $case->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'This case is no longer waiting for this response.']);
            }
            $case->record('replied', $data['message']);
            $case->notifyStaff();
        });

        return to_route('disputes.index', ['case' => $dispute])->with('notice', 'Response sent to the review team.');
    }

    public function review(Request $request, int $dispute, ReviewContentDispute $review): RedirectResponse
    {
        $data = $request->validate([
            'version' => 'required|integer|min:1', 'report_version' => 'sometimes|integer|min:1',
            'revision' => 'sometimes|integer|min:0',
            'decision' => 'required|in:waiting,accepted,declined,closed',
            'message' => 'required|string|min:10|max:2000',
        ]);
        $review->handle($request->user(), $dispute, $data);

        return to_route('admin.disputes.index', ['case' => $dispute])->with('notice', $data['decision'] === 'waiting'
            ? 'Additional information requested.' : 'Decision recorded.');
    }
}
