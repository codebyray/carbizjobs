<?php

namespace App\Http\Controllers;

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\ContactRequest;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SubmissionController
{
    public function index(Request $request): View
    {
        $submissions = $request->user()->submissions()->latest('id')->paginate(12);

        return view('candidate.submissions', compact('submissions'));
    }

    public function create(Request $request, int $listing): View|RedirectResponse
    {
        $user = $request->user();
        $existing = $user->submissions()->where('job_listing_id', $listing)->first();
        if ($existing) {
            return to_route('candidate.submissions.show', $existing);
        }

        Gate::authorize('applications.own.create');
        $job = $this->opening($user, $listing);

        return view('candidate.apply', compact('job', 'user'));
    }

    public function store(Request $request, int $listing): RedirectResponse
    {
        $data = $request->validate([
            'experience' => ['required', 'string', 'max:2000'],
            'consent' => ['accepted'],
            'published_at' => ['required', 'integer'],
        ]);

        $submission = DB::transaction(function () use ($request, $listing, $data) {
            $user = $request->user();
            $job = $this->opening($user, $listing, lock: true);
            if ($job->published_at->timestamp !== (int) $data['published_at']) {
                throw ValidationException::withMessages(['listing' => 'This job was republished. Review the current listing before applying.']);
            }

            $existing = $user->submissions()->where('job_listing_id', $job->id)->first();
            if ($existing) {
                return $existing;
            }

            $submission = $user->submissions()->make();
            $submission->listing()->associate($job);
            $submission->owner_id = $job->employer->user_id;
            $submission->job_title = $job->title;
            $submission->company_name = $job->publicCompanyName();
            $submission->applicant = ['name' => $user->name, 'email' => $user->email, 'experience' => $data['experience']];
            $submission->save();

            return $submission;
        });

        return to_route('candidate.submissions.show', $submission)->with('notice', $submission->wasRecentlyCreated
            ? 'Application submitted.' : 'You already applied to this listing.');
    }

    public function show(Request $request, int $id): View
    {
        $submission = $request->user()->submissions()->with(['listing' => fn ($job) => $job->visible()])->findOrFail($id);

        return view('candidate.submission', compact('submission'));
    }

    public function withdraw(Request $request, int $id): RedirectResponse
    {
        $changed = $request->user()->submissions()->whereKey($id)->whereNull('withdrawn_at')->update(['withdrawn_at' => now()]);
        if (! $changed) {
            $request->user()->submissions()->findOrFail($id);
        }

        return to_route('candidate.submissions.show', $id)->with('notice', $changed
            ? 'Application withdrawn.' : 'This application was already withdrawn.');
    }

    public function review(Request $request, int $id): RedirectResponse
    {
        $submission = DB::transaction(function () use ($request, $id) {
            $entry = ApplicationSubmission::receivedBy($request->user())->lockForUpdate()->findOrFail($id);
            if (! $entry->reviewed_at) {
                $entry->reviewed_at = now();
                $entry->save();
            }

            return $entry;
        });

        return to_route('employer.listings.show', $submission->job_listing_id)
            ->withFragment('applicants')->with('notice', 'Application marked as reviewed.');
    }

    private function opening(User $user, int $id, bool $lock = false): JobListing
    {
        $job = JobListing::discoverable()->where('link_type', LinkType::OnSite)
            ->whereHas('employer.user', fn ($owner) => $owner->activePortalMember('employer',
                'employer.dashboard.view', 'jobs.own.view', 'applications.own.view'))
            ->with('employer')->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);

        abort_if($job->employer->user_id === $user->id || ContactRequest::receivedBy($user)
            ->where('sender_id', $job->employer->user_id)->where('status', 'blocked')->exists(), 403);

        return $job;
    }
}
