<?php

namespace App\Http\Controllers\Employer;

use App\Enums\HiringStage;
use App\Models\ApplicationSubmission;
use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\HiringMember;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Support\ScreeningQuestions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ApplicantController
{
    public function index(Request $request): View
    {
        $viewer = $request->user();
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'question' => 'nullable|string|max:200',
            'match' => ['sometimes', 'string', Rule::in(array_keys(ScreeningQuestions::FILTERS))],
            'answer' => ['exclude_if:match,answered,skipped', 'required_if:match,equals,min,max', 'nullable', 'string', 'max:1000',
                Rule::when(in_array($request->input('match'), ['min', 'max'], true), ScreeningQuestions::NUMBER)],
            'listing' => 'nullable|integer|min:1',
            'application' => 'nullable|integer|min:1',
            'status' => 'nullable|in:new,reviewed,invited,interested,declined,rejected,hired',
            'pipeline' => 'nullable|in:waiting,added,assigned,unassigned,mine',
            'resume' => 'nullable|in:attached,none',
            'sort' => 'nullable|in:newest,oldest,unread',
            'page' => 'nullable|integer|min:1|max:100000',
        ]);
        $query = ApplicationSubmission::readableByEmployer($viewer);
        $jobs = JobListing::whereIn('id', (clone $query)->select('job_listing_id'))
            ->with('employer:id,name')->orderBy('title')->get(['id', 'title', 'employer_id', 'application_questions']);
        if (isset($filters['application'])) {
            $query->whereKey($filters['application']);
            abort_unless((clone $query)->exists(), 404);
        }
        if (isset($filters['listing'])) {
            $query->where('job_listing_id', $filters['listing']);
        }
        match ($filters['status'] ?? null) {
            'invited' => $query->whereNotNull('invited_at')->whereNull('replied_at')->whereNull('rejected_at')->whereNull('hired_at'),
            'interested', 'declined' => $query->where('interview_reply', $filters['status'])->whereNull('rejected_at')->whereNull('hired_at'),
            'rejected' => $query->whereNotNull('rejected_at'),
            'hired' => $query->whereNotNull('hired_at'),
            'new' => $query->whereNull('reviewed_at'),
            'reviewed' => $query->whereNotNull('reviewed_at'),
            default => null,
        };
        match ($filters['pipeline'] ?? null) {
            'waiting' => $query->doesntHave('pipelineEntry'),
            'added' => $query->has('pipelineEntry'),
            'assigned' => $query->whereHas('pipelineEntry', fn ($q) => $q->whereNotNull('assigned_to')),
            'unassigned' => $query->whereDoesntHave('pipelineEntry', fn ($q) => $q->whereNotNull('assigned_to')),
            'mine' => $query->whereHas('pipelineEntry', fn ($q) => $q->where('assigned_to', $viewer->id)),
            default => null,
        };

        // Search only authorized snapshots, without indexing private names or email in plaintext.
        $screening = isset($filters['question']) || isset($filters['answer']) || ($filters['match'] ?? 'contains') !== 'contains';
        if (isset($filters['q']) || isset($filters['resume']) || $screening) {
            $matches = (clone $query)->select('id', 'applicant', 'job_title', 'company_name')->lazyById(50)
                ->filter(function ($entry) use ($filters, $screening) {
                    $details = $entry->applicant;
                    if ($screening && ! ScreeningQuestions::matches($details['responses'] ?? [], $filters)) {
                        return false;
                    }
                    if (isset($filters['resume']) && isset($details['resume']) !== ($filters['resume'] === 'attached')) {
                        return false;
                    }

                    return ! isset($filters['q']) || Str::contains(implode(' ', [
                        $details['name'], $details['email'], $entry->job_title, $entry->company_name,
                    ]), $filters['q'], ignoreCase: true);
                })->pluck('id')->all();
            $query->whereIntegerInRaw('id', $matches);
        }

        $submissions = $query->withVisibleInterview($viewer)
            ->withCount(['portfolioProjects' => fn ($projects) => $projects->readableBy($viewer)])
            ->with(['listing.employer:id,name', 'pipelineEntry.assignee:id,name'])
            ->when(($filters['sort'] ?? '') === 'unread', fn ($q) => $q->orderByRaw('case when reviewed_at is null then 0 else 1 end'))
            ->orderBy('id', ($filters['sort'] ?? '') === 'oldest' ? 'asc' : 'desc')
            ->paginate(12)->appends($filters);
        $contactable = ApplicationSubmission::contactable()->where('owner_id', $viewer->id)
            ->whereKey($submissions->getCollection()->modelKeys())->pluck('id');
        $owned = $submissions->getCollection()->where('owner_id', $viewer->id);
        $owned->load(['communications' => fn ($q) => $q->latest('id')]);
        $companyIds = $submissions->getCollection()->pluck('listing.employer_id')->unique();
        $recruiters = HiringMember::recruiters()->where('owner_id', $viewer->id)
            ->whereIn('employer_id', $companyIds)->with('user:id,name')->get()->groupBy('employer_id');

        $offers = JobOffer::visibleTo($viewer)->where('owner_id', $viewer->id)->whereNull('superseded_at')
            ->whereIn('job_listing_id', $submissions->pluck('job_listing_id'))
            ->whereIn('candidate_id', $submissions->pluck('user_id'))
            ->get(['id', 'job_listing_id', 'candidate_id', 'status', 'expires_at', 'hired_at'])
            ->keyBy(fn ($offer) => $offer->job_listing_id.'-'.$offer->candidate_id);

        $selectable = $owned->filter(function ($entry) use ($offers, $contactable, $viewer) {
            $offer = $offers->get($entry->job_listing_id.'-'.$entry->user_id);

            return $viewer->can('applications.own.update') && $contactable->contains($entry->id)
                && ! $entry->hired_at && ! $entry->rejected_at && ! $entry->latestInterview?->active_until->isFuture()
                && ! in_array($offer?->state(), ['pending', 'accepted', 'hired'], true);
        })->modelKeys();

        $badges = CandidateCertification::forApplicants($viewer, $submissions->pluck('user_id'));

        return view('employer.applicants', compact('screening', 'selectable', 'badges', 'offers', 'submissions', 'jobs', 'filters', 'recruiters', 'contactable'));
    }

    public function pipeline(Request $request, int $id): RedirectResponse
    {
        $owner = $request->user();
        $data = $request->validate([
            'revision' => 'required|integer|min:0',
            'stage' => ['required_if:revision,0', Rule::enum(HiringStage::class)],
            'assigned_to' => 'present|nullable|integer|min:1',
        ]);

        DB::transaction(function () use ($data, $id, $owner) {
            $submission = ApplicationSubmission::receivedBy($owner)->lockForUpdate()->findOrFail($id);
            $job = $submission->listing()->lockForUpdate()->firstOrFail();
            $card = $submission->pipelineEntry()->lockForUpdate()->first();
            if ((int) $data['revision'] !== ($card?->revision ?? 0)) {
                throw ValidationException::withMessages(['revision' => 'This application changed. Refresh before editing again.']);
            }
            if (! $card) {
                // Reuse a sourced card for this person and job, preserving stages, notes and history.
                $card = PipelineEntry::where('user_id', $owner->id)->where('job_listing_id', $job->id)
                    ->whereIn('candidate_profile_id', CandidateProfile::where('user_id', $submission->user_id)->select('id'))
                    ->lockForUpdate()->first();
                if ($card) {
                    $card->revision++;
                } else {
                    $card = new PipelineEntry;
                    $card->user_id = $owner->id;
                    $card->employer_id = $job->employer_id;
                    $card->job_listing_id = $job->id;
                    $card->stage = HiringStage::from($data['stage']);
                    $card->revision = 1;
                }
                $card->application_submission_id = $submission->id;
                $card->saveOrFail();
                if ($card->wasRecentlyCreated) {
                    $card->record($card->stage, actor: $owner->id);
                }
            }
            $card->updateAssignment($data['assigned_to'], $owner);
        }, 3);

        return back(fallback: route('employer.applicants.index'))->with('notice', $data['revision'] ? 'Recruiter assignment saved.' : 'Applicant linked to the recruiting pipeline.');
    }
}
