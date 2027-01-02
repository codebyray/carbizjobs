<?php

namespace App\Http\Controllers;

use App\Actions\ContactCandidate;
use App\Enums\NoticeTopic;
use App\Models\CandidateInterest;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\GeneralApplication;
use App\Models\JobInvitation;
use App\Models\PipelineEntry;
use App\Models\PlatformSetting;
use App\Models\PortfolioProject;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CandidateInterestController
{
    private function options(User $candidate, string $slug, ?int $listing, bool $lock = false): array
    {
        $company = CandidateInterest::accepting($candidate)->where('profile_slug', $slug)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        $job = $listing === null ? null : $company->publicOpenings()->forHiring()
            ->whereDoesntHave('submissions', fn ($q) => $q->where('user_id', $candidate->id))
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($listing);

        $interests = CandidateInterest::active()->where('user_id', $candidate->id)->where('employer_id', $company->id);
        $existing = (clone $interests)->where('job_listing_id', $job?->id)->first();
        $community = $company->accept_general_applications && ! $interests->whereNotNull('community_at')->exists()
            && ! GeneralApplication::receivedBy($company->user)->community()->where('employer_id', $company->id)->where('user_id', $candidate->id)->exists();
        $profile = PlatformSetting::option('candidate_directory') ? CandidateProfile::shared()->where('user_id', $candidate->id)->first() : null;
        $portfolio = $profile && PortfolioProject::onProfile($profile, true)->exists();
        $recipient = CandidateInterest::recipient($candidate, $company, $job);

        return compact('company', 'job', 'existing', 'community', 'profile', 'portfolio', 'recipient');
    }

    public function create(Request $request, string $slug, ?int $listing = null): View|RedirectResponse
    {
        $options = $this->options($request->user(), $slug, $listing);

        return $options['existing'] ? to_route('candidate.interests.show', $options['existing']) : view('interests.create', $options);
    }

    public function store(Request $request, string $slug, ?int $listing = null): RedirectResponse
    {
        $candidate = $request->user();

        return DB::transaction(function () use ($request, $candidate, $slug, $listing) {
            $options = $this->options($candidate, $slug, $listing, true);
            if ($options['existing']) {
                return to_route('candidate.interests.show', $options['existing']);
            }
            $sharing = ['intro'];
            if ($options['profile']) {
                $sharing[] = 'profile';
            }
            if ($options['portfolio']) {
                $sharing[] = 'portfolio';
            }
            $data = $request->validate([
                'recipient' => ['required', 'string', Rule::in([$options['recipient']])],
                'interest_body' => ['required', 'string', 'max:700', ContactCandidate::NO_CONTACT_DETAILS],
                'sharing' => ['required', Rule::in($sharing)],
                'community' => ['sometimes', 'boolean', Rule::prohibitedIf(! $options['community'])],
                'consent' => 'accepted',
            ], [
                'interest_body.not_regex' => 'Leave links, email addresses and phone numbers out of your introduction.',
                'recipient.in' => 'The recipient changed. Review the company and opening before sending.',
                'sharing.in' => 'Check your profile and portfolio visibility or send just your introduction.',
            ]);

            $company = $options['company'];
            $job = $options['job'];
            $entry = CandidateInterest::forceCreate([
                'user_id' => $candidate->id, 'employer_id' => $company->id, 'owner_id' => $company->user_id,
                'company_name' => $company->name, 'job_listing_id' => $job?->id, 'job_title' => $job?->title,
                'listing_published_at' => $job?->published_at,
                'introduction' => ['name' => $candidate->name, 'body' => $data['interest_body']],
                'candidate_profile_id' => $data['sharing'] === 'intro' ? null : $options['profile']->id,
                'highlight_portfolio' => $data['sharing'] === 'portfolio',
                'community_at' => $request->boolean('community') ? now() : null,
            ]);

            NoticeCenter::send($company->user, NoticeTopic::ApplicantActivity, 'New expression of interest',
                'A candidate sent an introduction. Review it in Candidate interest.', 'employer.interests.show',
                ['id' => $entry->id], 'interest-'.$entry->id, ['interest' => $entry->id]);

            return to_route('candidate.interests.show', $entry)->with('notice', 'Introduction sent. You can still apply separately.');
        }, 3);
    }

    public function history(Request $request): View
    {
        $entries = CandidateInterest::where('user_id', $request->user()->id)->latest('id')->paginate(12);

        return view('interests.index', ['entries' => $entries, 'inbox' => false]);
    }

    public function inbox(Request $request): View
    {
        $filters = $request->validate(['status' => 'nullable|in:new,reviewed,invited,community', 'company' => 'nullable|integer|min:1']);
        $companies = $request->user()->employers()->orderBy('name')->get(['id', 'name']);
        $entries = CandidateInterest::receivedBy($request->user())
            ->when($filters['company'] ?? null, fn ($q, $id) => $q->where('employer_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => match ($status) {
                'new' => $q->whereNull('reviewed_at'),
                'reviewed' => $q->whereNotNull('reviewed_at')->whereNull('invited_at'),
                'invited' => $q->whereNotNull('invited_at'),
                'community' => $q->whereNotNull('community_at'),
            })->latest('id')->paginate(12)->withQueryString();

        return view('interests.index', compact('entries', 'companies') + ['inbox' => true]);
    }

    public function receipt(Request $request, int $id): View
    {
        $entry = CandidateInterest::where('user_id', $request->user()->id)->findOrFail($id);
        $active = CandidateInterest::active()->whereKey($id)->exists();
        $invitation = $entry->invited_at && CandidateInterest::invited()->whereKey($id)->exists()
            ? $entry->invitedJob()->where('employer_id', $entry->employer_id)->where('published_at', $entry->invited_publication)->first() : null;

        return view('interests.show', compact('entry', 'active', 'invitation') + ['inbox' => false]);
    }

    public function withdraw(Request $request, int $id): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:withdraw,leave,unshare'])['action'];
        $changes = match ($action) {
            'withdraw' => CandidateInterest::clearAccess() + ['withdrawn_at' => now()],
            'leave' => ['community_at' => null],
            'unshare' => ['candidate_profile_id' => null, 'highlight_portfolio' => false],
        };
        $updated = CandidateInterest::where('user_id', $request->user()->id)->whereNull('withdrawn_at')
            ->whereNull('closed_at')->whereKey($id)->update($changes);
        abort_unless($updated, 404);

        return to_route('candidate.interests.show', $id)->with('notice', match ($action) {
            'withdraw' => 'Interest withdrawn.', 'leave' => 'You left the talent community.', 'unshare' => 'Profile link removed.',
        });
    }

    public function show(Request $request, int $id): View
    {
        $owner = $request->user();
        $entry = CandidateInterest::receivedBy($owner)->findOrFail($id);
        $profile = $entry->candidate_profile_id && PlatformSetting::option('candidate_directory')
            ? CandidateProfile::visibleTo($owner)->where('user_id', $entry->user_id)->find($entry->candidate_profile_id) : null;
        $projects = $profile && $entry->highlight_portfolio ? PortfolioProject::onProfile($profile, true)->count() : 0;
        $positions = $profile?->discoverable ? $entry->openings()
            ->whereNotIn('id', PipelineEntry::where('user_id', $owner->id)->where('candidate_profile_id', $profile->id)->select('job_listing_id'))
            ->orderBy('title')->get() : collect();
        $openings = $entry->invited_at ? collect() : $entry->invitationOptions()->orderBy('title')->get();

        return view('interests.show', compact('entry', 'profile', 'projects', 'positions', 'openings') + ['inbox' => true]);
    }

    public function review(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:review,invite,close', 'job_listing_id' => 'required_if:action,invite|integer|min:1',
        ]);

        return DB::transaction(function () use ($request, $id, $data) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            $entry = CandidateInterest::receivedBy($owner)->lockForUpdate()->findOrFail($id);
            if ($data['action'] === 'close') {
                $entry->forceFill(CandidateInterest::clearAccess() + ['closed_at' => now()])->saveOrFail();

                return to_route('employer.interests.index')->with('notice', 'Introduction closed.');
            }

            $entry->reviewed_at ??= now();
            if ($data['action'] === 'invite') {
                $this->invite($owner, $entry, $data['job_listing_id']);
            } else {
                $entry->saveOrFail();
            }

            return to_route('employer.interests.show', $entry)->with('notice', $data['action'] === 'invite' ? 'Invitation sent.' : 'Marked as reviewed.');
        }, 3);
    }

    // This limited invitation does not require a directory profile or authorize private messaging.
    private function invite(User $owner, CandidateInterest $entry, int $jobId): void
    {
        $company = $owner->employers()->publicCareers()->lockForUpdate()->findOrFail($entry->employer_id);
        if ($entry->invited_at || $owner->messagingPauseUntil()
            || ContactRequest::receivedBy($entry->candidate)->preventsContact($owner)->exists()
            || JobInvitation::receivedBy($entry->candidate)->preventsContact($owner)->exists()
            || CandidateInterest::invited()->where('owner_id', $owner->id)->where('user_id', $entry->user_id)->exists()) {
            throw ValidationException::withMessages(['action' => 'An invitation is unavailable. Check for a pending request or recent invitation.']);
        }
        $job = $entry->invitationOptions()->lockForUpdate()->findOrFail($jobId);
        ContactCandidate::reserve($owner, $company);
        $entry->forceFill(['invited_job_id' => $job->id, 'invited_publication' => $job->published_at, 'invited_at' => now()])->saveOrFail();
        NoticeCenter::send($entry->candidate, NoticeTopic::JobInvitations, 'You’re invited to apply',
            'Review the opening in My interests.', 'candidate.interests.show', ['id' => $entry->id],
            'interest-invite-'.$entry->id, ['interest' => $entry->id]);
    }
}
