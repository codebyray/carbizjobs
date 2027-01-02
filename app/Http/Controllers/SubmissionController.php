<?php

namespace App\Http\Controllers;

use App\Actions\InviteCandidate;
use App\Events\PortalChanged;
use App\Models\ApplicationSubmission;
use App\Models\CandidateResume;
use App\Models\ContactRequest;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\ListingView;
use App\Models\PortfolioProject;
use App\Models\User;
use App\Services\ApplicationNotices;
use App\Services\ApplicationPerformance;
use App\Services\ApplicationTimeline;
use App\Services\HiringFeedback;
use App\Services\InterviewManagement;
use App\Services\ListingEvents;
use App\Services\ResumeDocument;
use App\Support\JobQualifications;
use App\Support\ScreeningQuestions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SubmissionController
{
    public function index(Request $request): View
    {
        $submissions = ApplicationSubmission::candidateHistory($request->user())->paginate(12);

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

        if (ListingView::countable($request, $job)) {
            ListingEvents::record($job, 'apply_start', ListingEvents::applicationSource($request, $job));
        }

        $resumes = $user->can('profile.own.view')
            ? $user->resumes()->orderByDesc('is_default')->latest('uploaded_at')->get(['id', 'label', 'filename', 'format', 'size', 'is_default', 'path', 'resume_draft_id', 'draft_revision'])
            : collect();

        $revisions = $resumes->isEmpty() ? collect() : $user->resumeDrafts()->pluck('revision', 'id');
        $outdated = $resumes->filter(fn ($file) => $file->hasNewerDraft($revisions))->map->selectionKey()->values();
        $projects = PortfolioProject::choices($user);

        return view('candidate.apply', compact('job', 'user', 'resumes', 'projects', 'outdated'));
    }

    public function store(Request $request, int $listing): RedirectResponse
    {
        $data = $request->validate([
            'experience' => ['required_without:resume', 'nullable', 'string', 'max:2000'],
            'resume' => ['nullable', 'string', 'size:64'],
            'projects' => ['sometimes', 'array', 'list', 'max:'.PortfolioProject::APPLICATION_LIMIT],
            'projects.*' => ['required', 'string', 'distinct', 'max:48'],
            'cover_letter' => ['nullable', 'string', 'max:4000'],
            'consent' => ['accepted'],
            'share_with_recruiter' => ['sometimes', 'boolean'],
            'published_at' => ['required', 'integer'],
            'version' => ['required', 'string', 'size:64'],
        ]);

        $copy = null;
        try {
            $submission = DB::transaction(function () use ($request, $listing, $data, &$copy) {
                $user = $request->user();
                $job = $this->opening($user, $listing, lock: true);
                if ($job->published_at->timestamp !== (int) $data['published_at']
                    || ! hash_equals($job->applicationVersion($user), $data['version'])) {
                    throw ValidationException::withMessages(['listing' => 'Application details changed. Review the listing and your answers again.']);
                }

                $existing = $user->submissions()->where('job_listing_id', $job->id)->first();
                if ($existing) {
                    return $existing;
                }

                $applicant = [
                    'name' => $user->name,
                    'email' => $user->email,
                    'experience' => $data['experience'] ?? null,
                    'cover_letter' => $data['cover_letter'] ?? null,
                    'qualifications' => JobQualifications::responses($request, $job),
                    'responses' => ScreeningQuestions::responses($request, $job->screeningQuestions()),
                ];
                if (isset($data['resume'])) {
                    Gate::authorize('profile.own.view');
                    // Lock the same owner row as replace/delete before reading the file.
                    User::lockForUpdate()->findOrFail($user->id);
                    $resume = $user->resumes()->lockForUpdate()->get()->first(
                        fn (CandidateResume $file) => hash_equals($file->selectionKey(), $data['resume'])
                    );
                    $disk = Storage::disk('local');
                    if (! $resume || ! $disk->exists($resume->path)) {
                        throw ValidationException::withMessages(['resume' => 'This resume changed or is unavailable. Choose a resume again.']);
                    }

                    $copy = 'resumes/'.$user->id.'/submitted/'.Str::uuid().'.bin';
                    if (! $disk->copy($resume->path, $copy)) {
                        throw ValidationException::withMessages(['resume' => 'Could not attach the resume. Please try again.']);
                    }
                    $applicant['resume'] = ['path' => $copy] + $resume->only('filename', 'format', 'size', 'preview_text');
                }

                $submission = $user->submissions()->make();
                $submission->listing()->associate($job);
                $submission->owner_id = $job->employer->user_id;
                $submission->job_title = $job->title;
                $submission->company_name = $job->publicCompanyName();
                $submission->share_with_recruiter = $request->boolean('share_with_recruiter');
                $submission->has_screening = $job->hasScreening();
                $submission->private_materials = ApplicationPerformance::materials($applicant, $resume ?? null);
                $submission->applicant = $applicant;
                $submission->save();
                if (! empty($data['projects'])) {
                    $selected = PortfolioProject::choices($user, lock: true)
                        ->filter(fn ($project) => in_array($project->selectionKey(), $data['projects'], true));
                    if ($selected->count() !== count($data['projects'])) {
                        throw ValidationException::withMessages(['projects' => 'A project changed or is no longer shared. Review your selection again.']);
                    }
                    $submission->portfolioProjects()->attach($selected->pluck('id'));
                }
                InviteCandidate::applied($submission, $user);
                ApplicationNotices::candidate($submission, 'submitted');
                ApplicationNotices::employer($submission, 'submitted');
                if (ListingView::countable($request, $job)) {
                    ListingEvents::submitted($request, $job, $submission);
                }

                return $submission;
            });
        } catch (Throwable $error) {
            if ($copy) {
                Storage::disk('local')->delete($copy);
            }
            throw $error;
        }

        return to_route('candidate.submissions.show', $submission)->with('notice', $submission->wasRecentlyCreated
            ? 'Application submitted.' : 'You already applied to this listing.');
    }

    public function candidateResume(Request $request, int $id): Response
    {
        $entry = $request->user()->submissions()->findOrFail($id);

        return $this->attachment($request, $entry);
    }

    public function employerResume(Request $request, int $id): Response
    {
        $entry = ApplicationSubmission::readableByEmployer($request->user())->findOrFail($id);

        return $this->attachment($request, $entry);
    }

    private function attachment(Request $request, ApplicationSubmission $entry): Response
    {
        $document = $entry->applicant['resume'] ?? null;
        abort_unless($document, 404);

        return ResumeDocument::serve($document, $request->boolean('preview'));
    }

    public function show(Request $request, int $id, ApplicationTimeline $history): View
    {
        $submission = $request->user()->submissions()->withVisibleInterview($request->user())
            ->with(['listing' => fn ($job) => $job->visible(), 'communications' => fn ($q) => $q->latest('id')])->findOrFail($id);

        $canReply = $submission->invited_at && ! $submission->replied_at && ! $submission->rejected_at
            && $request->user()->can('applications.own.update')
            && ApplicationSubmission::contactable()->whereKey($id)->exists();

        $offer = JobOffer::forApplication($submission)->visibleTo($request->user())->first();

        $canAnswer = $submission->communications->first()?->awaitingAnswer()
            && ! $submission->hired_at && ! $submission->rejected_at && ! $submission->invited_at
            && ! in_array($offer?->state(), ['pending', 'accepted', 'hired'], true)
            && $request->user()->can('applications.own.update')
            && ApplicationSubmission::contactable()->whereKey($id)->exists();

        $timeline = $history->forCandidate($submission, $request->user(), $offer);

        if ($request->user()->can('profile.own.view')) {
            $submission->load(['portfolioProjects' => fn ($q) => $q->where('portfolio_projects.user_id', $request->user()->id)]);
        }

        $feedback = HiringFeedback::prompt($request->user(), $submission->job_listing_id);

        return view('candidate.submission', compact('feedback', 'submission', 'canReply', 'canAnswer', 'offer', 'timeline'));
    }

    public function unlinkProject(Request $request, int $id, int $project): RedirectResponse
    {
        $entry = $request->user()->submissions()->findOrFail($id);
        abort_unless($entry->portfolioProjects()->detach($project), 404);

        return to_route('candidate.submissions.show', $entry)->with('notice', 'Project removed from this application.');
    }

    public function withdraw(Request $request, int $id): RedirectResponse
    {
        $changed = DB::transaction(function () use ($request, $id) {
            $entry = $request->user()->submissions()->lockForUpdate()->findOrFail($id);
            if ($entry->withdrawn_at) {
                return false;
            }
            if (ApplicationSubmission::contactable()->whereKey($id)->exists()) {
                ApplicationNotices::employer($entry, 'withdrawn');
            }
            $appointments = Interview::where('application_submission_id', $entry->id)->where('active_until', '>', now());
            foreach ((clone $appointments)->whereNotNull('interviewer_approved_at')->lockForUpdate()->get() as $meeting) {
                InterviewManagement::notifyRemoval($meeting);
            }
            $appointments->update(['status' => 'cancelled', 'active_until' => now(), 'revision' => DB::raw('revision + 1')]);
            JobOffer::forApplication($entry)->pending()->update(['status' => 'withdrawn', 'resolved_at' => now()]);
            PortalChanged::notify($request->user());
            $entry->portfolioProjects()->detach();
            $entry->withdrawn_at = now();
            $entry->save();
            $card = $entry->pipelineEntry()->lockForUpdate()->first();
            if ($card?->candidate_profile_id) {
                // Preserve a previously sourced profile and its independent history.
                $card->application_submission_id = null;
                $card->revision++;
                $card->save();
            } elseif ($card) {
                $card->delete();
            }

            return true;
        }, 3);

        return to_route('candidate.submissions.show', $id)->with('notice', $changed
            ? 'Application withdrawn.' : 'This application was already withdrawn.');
    }

    public function review(Request $request, int $id): RedirectResponse
    {
        $submission = DB::transaction(function () use ($request, $id) {
            $entry = ApplicationSubmission::readableByEmployer($request->user())->lockForUpdate()->findOrFail($id);
            if (! $entry->reviewed_at) {
                $entry->reviewed_at = now();
                $entry->save();
                if (ApplicationSubmission::contactable()->whereKey($id)->exists()) {
                    ApplicationNotices::candidate($entry, 'reviewed');
                }
            }

            return $entry;
        });

        if ($request->boolean('inbox') || $submission->owner_id !== $request->user()->id) {
            return back(fallback: route('employer.applicants.index'))->with('notice', 'Application marked as reviewed.');
        }

        return to_route('employer.listings.show', $submission->job_listing_id)
            ->withFragment('applicants')->with('notice', 'Application marked as reviewed.');
    }

    private function opening(User $user, int $id, bool $lock = false): JobListing
    {
        $job = JobListing::visible()->forHiring()
            ->whereHas('employer.user', fn ($owner) => $owner->activePortalMember('employer',
                'employer.dashboard.view', 'jobs.own.view', 'applications.own.view'))
            ->with('employer')->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);

        abort_unless($job->acceptsOnSite(), 404);
        abort_if($job->employer->user_id === $user->id || ContactRequest::receivedBy($user)
            ->where('sender_id', $job->employer->user_id)->where('status', 'blocked')->exists(), 403);

        return $job;
    }
}
