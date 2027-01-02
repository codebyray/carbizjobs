<?php

namespace App\Http\Controllers;

use App\Actions\ContactCandidate;
use App\Actions\InviteCandidate;
use App\Models\CandidateProfile;
use App\Models\JobInvitation;
use App\Models\JobInvitationTemplate;
use App\Models\PipelineEntry;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class JobInvitationController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $incoming = $request->routeIs('candidate.*');
        $filters = $request->validate(['invitation' => 'nullable|integer|min:1', 'status' => 'nullable|in:pending,accepted,declined,applied,closed']);
        $query = $incoming ? JobInvitation::receivedBy($user) : JobInvitation::sentBy($user);
        $status = $filters['status'] ?? null;
        $active = JobInvitation::actionable()->select('id');
        match ($status) {
            'pending', 'accepted' => $query->where('status', $status)->whereIn('id', $active),
            'applied' => $query->whereNotNull('application_submission_id'),
            'declined' => $query->where('status', 'declined'),
            'closed' => $query->whereNull('application_submission_id')->where('status', '!=', 'declined')->whereNotIn('id', $active),
            default => null,
        };
        if (! $incoming) {
            $query->withExists(['submission as readable_application' => fn ($submission) => $submission->receivedBy($user)])
                ->addSelect(['card_id' => PipelineEntry::forTeam($user)->select('id')->where('user_id', $user->id)
                    ->whereColumn('pipeline_entries.candidate_profile_id', 'job_invitations.candidate_profile_id')
                    ->whereColumn('pipeline_entries.job_listing_id', 'job_invitations.job_listing_id')->limit(1)]);
        }
        $invitations = $query->with(['company:id,name,user_id', 'job' => fn ($job) => $job->publiclyAttributed()->forHiring()])
            ->when($incoming, fn ($q) => $q->with(['company.ownerIdentity', 'company.currentVerification', 'recruiter' => fn ($q) => $q->forRecipient($user->id)]),
                fn ($q) => $q->with('profile:id,display_name,handle'))
            ->when($filters['invitation'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->latest('id')->paginate(12)->appends($filters);
        $open = $active->whereKey($invitations->modelKeys())->pluck('id');

        return response()->view('invitations.index', compact('invitations', 'incoming', 'filters', 'open'))->header('Cache-Control', 'private, no-store');
    }

    public function compose(Request $request, int $profile): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless(PlatformSetting::option('candidate_directory') && CandidateProfile::approvedEmployer($user), 404);
        $input = $request->validate(['company' => 'nullable|integer|min:1', 'job' => 'nullable|integer|min:1', 'origin' => 'nullable|string|max:2048']);
        $candidate = JobInvitation::prospects($user)->find($profile);
        if (! $candidate) {
            return to_route('employer.invitations.index')->withErrors(['candidate' => 'This candidate is unavailable for an invitation. Check for a pending request.']);
        }
        $jobs = JobInvitation::openings($user, $candidate)->with(['employer:id,name', 'employer.authorizedRecruiters'])->orderBy('title')
            ->when($input['company'] ?? null, fn ($q, $company) => $q->where('employer_id', $company))
            ->get(['id', 'title', 'employer_id', 'city', 'state_code', 'expires_at', 'link_type', 'apply_url']);
        $selected = $jobs->find($request->old('job_listing_id', $input['job'] ?? null));
        $templates = JobInvitationTemplate::where('sender_id', $user->id)->orderBy('name')->get();

        return response()->view('invitations.compose', compact('candidate', 'jobs', 'templates', 'selected'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $profile, InviteCandidate $action): RedirectResponse
    {
        abort_unless(PlatformSetting::option('candidate_directory'), 404);
        $data = $request->validate([
            'employer_id' => 'required|integer|min:1',
            'recruiter_profile_id' => 'nullable|integer|min:1',
            'job_listing_id' => 'required|integer|min:1',
            'message' => ContactCandidate::MESSAGE_RULES,
            'pipeline' => 'sometimes|boolean',
            'origin' => 'nullable|string|max:2048',
        ], ['message.not_regex' => 'Leave out links, phone numbers and email addresses.']);
        $invite = $action->send($request->user(), $profile, $data);

        return to_route('employer.invitations.index', ['invitation' => $invite->id])->with('notice', 'Invitation sent.');
    }

    public function respond(Request $request, int $id, InviteCandidate $action): RedirectResponse
    {
        $input = $request->validate(['action' => 'required|in:accept,decline']);
        $action->respond($request->user(), $id, $input['action']);

        return to_route('candidate.invitations.index', ['invitation' => $id])->with('notice', $input['action'] === 'accept'
            ? 'Invitation accepted. You can now apply.' : 'Invitation declined.');
    }

    public function templates(Request $request): Response
    {
        $templates = JobInvitationTemplate::where('sender_id', $request->user()->id)->orderBy('name')->paginate(12);

        return response()->view('invitations.templates', compact('templates'))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $owner = $request->user()->id;
        $template = $id ? JobInvitationTemplate::where('sender_id', $owner)->findOrFail($id) : new JobInvitationTemplate;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('job_invitation_templates')->where('sender_id', $owner)->ignore($id)],
            'message' => ContactCandidate::MESSAGE_RULES,
        ], ['message.not_regex' => 'Leave out links, phone numbers and email addresses.']);
        $template->sender_id = $owner;
        $template->name = $data['name'];
        $template->message = $data['message'];
        $template->saveOrFail();

        return to_route('employer.invitations.templates')->with('notice', 'Invitation template saved.');
    }

    public function remove(Request $request, int $id): RedirectResponse
    {
        JobInvitationTemplate::where('sender_id', $request->user()->id)->findOrFail($id)->delete();

        return to_route('employer.invitations.templates')->with('notice', 'Invitation template deleted.');
    }
}
