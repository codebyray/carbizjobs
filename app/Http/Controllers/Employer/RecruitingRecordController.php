<?php

namespace App\Http\Controllers\Employer;

use App\Models\ApplicationSubmission;
use App\Models\CandidateCertification;
use App\Models\ContactRequest;
use App\Models\Interview;
use App\Models\JobInvitation;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\PortfolioProject;
use App\Models\SavedCandidate;
use App\Models\User;
use App\Services\HiringCollaboration;
use App\Services\RecruitingGuide;
use App\Services\RecruitingTimeline;
use App\Support\ContactOptions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

final class RecruitingRecordController
{
    public function application(Request $request, int $id): Response
    {
        $viewer = $request->user();
        $entry = ApplicationSubmission::readableByEmployer($viewer)->findOrFail($id);
        $card = PipelineEntry::forTeam($viewer)->withExists('confirmedHire')->where('application_submission_id', $entry->id)
            ->where('user_id', $entry->owner_id)->where('job_listing_id', $entry->job_listing_id)->first();

        if (! $card && $viewer->id === $entry->owner_id) {
            // A sourced card may predate Quick Apply. Match only the exact person, owner and job.
            $card = PipelineEntry::accessibleTo($viewer)->withExists('confirmedHire')->whereNull('application_submission_id')
                ->where('job_listing_id', $entry->job_listing_id)
                ->whereHas('profile', fn ($profile) => $profile->where('user_id', $entry->user_id))->first();
        }

        return $this->record($request, $entry, $card);
    }

    public function pipeline(Request $request, int $id): Response
    {
        $viewer = $request->user();
        $card = PipelineEntry::forTeam($viewer)->withExists('confirmedHire')->findOrFail($id);
        $entry = $card->application_submission_id
            ? ApplicationSubmission::readableByEmployer($viewer)->where('owner_id', $card->user_id)
                ->where('job_listing_id', $card->job_listing_id)->find($card->application_submission_id)
            : null;

        if (! $card->application_submission_id && $card->user_id === $viewer->id && $card->profile) {
            $entry = ApplicationSubmission::receivedBy($viewer)->where('job_listing_id', $card->job_listing_id)
                ->where('user_id', $card->profile->user_id)->first();
        }

        return $this->record($request, $entry, $card);
    }

    public function shortlist(Request $request, int $id): Response
    {
        $viewer = $request->user();
        $saved = SavedCandidate::accessibleTo($viewer)->with(['profile', 'shortlists:id,name'])->findOrFail($id);

        return $this->record($request, saved: $saved);
    }

    private function record(Request $request, ?ApplicationSubmission $entry = null, ?PipelineEntry $card = null, ?SavedCandidate $saved = null): Response
    {
        $viewer = $request->user();
        $owner = $saved !== null || ($entry?->owner_id ?? $card->user_id) === $viewer->id;
        $profile = $saved?->profile ?? $card?->profile;
        $candidate = $entry?->user_id ?? $profile?->user_id;
        $listing = $entry?->listing ?? $card?->listing;
        $company = $listing?->employer;
        $name = $entry?->applicant['name'] ?? $profile?->display_name ?? $card->candidateName();
        $canEdit = $viewer->can('applications.own.update');
        $positions = $contacts = $meetings = $offers = collect();
        $contactOptions = [];
        $contactable = false;

        if ($request->query('tab') === 'team') {
            abort_unless($card, 404);
            $team = HiringCollaboration::panel($request, $card);

            return response()->view('employer.records.show', compact(
                'team', 'card', 'owner', 'name', 'profile', 'listing', 'company'
            ))->header('Cache-Control', 'private, no-store');
        }

        if ($owner && $candidate && $listing) {
            $meetings = Interview::ownedBy($viewer)->forCandidate($candidate)
                ->where('job_listing_id', $listing->id)->latest('id')->get();
            $offers = JobOffer::visibleTo($viewer)->where('owner_id', $viewer->id)
                ->where('job_listing_id', $listing->id)->where('candidate_id', $candidate)
                ->latest('id')->get(['id', 'revision', 'status', 'expires_at', 'resolved_at', 'superseded_at', 'hired_at', 'created_at']);
        }

        if ($request->query('tab') === 'activity') {
            $timeline = (new RecruitingTimeline)->forRecord($request, $entry, $card, $saved, $meetings, $offers);

            return response()->view('employer.records.show', compact(
                'timeline', 'card', 'owner', 'name', 'profile', 'saved', 'listing', 'company'
            ))->header('Cache-Control', 'private, no-store');
        }

        // A team card can be anonymous. Never resolve a hidden identity from a related submission.
        if ($owner && $candidate) {
            $positions = $this->positions($viewer, $candidate, $company?->id);
            if ($listing) {
                $positions->forget($listing->id);
            }
            $contacts = ContactRequest::sentBy($viewer)->whereHas('profile', fn ($q) => $q->where('user_id', $candidate))
                ->whereIn('status', ['pending', 'accepted'])->with('company:id,name')->latest('id')->get(['id', 'employer_id', 'status'])
                ->keyBy('employer_id');
            if ($profile && ! $entry?->rejected_at && ! $entry?->hired_at && ! $contacts->has($company?->id)
                && ! in_array($card?->stage, PipelineEntry::CLOSED, true)) {
                $contactOptions = ContactOptions::forProfiles($viewer, [$profile->id], companyCard: true);
                if ($contactOptions) {
                    $choices = $contactOptions['companies']->reject(fn ($option) => $contacts->has($option->id)
                        || ($company && $option->id !== $company->id));
                    $contactOptions = $choices->isEmpty() ? [] : ['companies' => $choices];
                }
            }

            if ($entry) {
                $entry->load(['latestInterview' => fn ($q) => $q->visibleTo($viewer), 'latestCommunication']);
                $contactable = $canEdit && ! $entry->hired_at && ! $entry->rejected_at
                    && ApplicationSubmission::contactable()->whereKey($entry->id)->exists();
            }
        }

        $contact = $contacts->get($company?->id);
        $active = $meetings->first(fn ($meeting) => $meeting->active_until->isFuture());
        $currentOffer = $offers->firstWhere('superseded_at', null);
        $hasOffer = in_array($currentOffer?->state(), ['pending', 'accepted', 'hired'], true);

        $visitedStages = $card?->activities()->whereNotNull('stage')->distinct()->pluck('stage') ?? collect();
        $invitation = $owner && $canEdit && ! $entry && $listing && $candidate
            ? JobInvitation::forPosition($viewer, $candidate, $listing->id)->actionable()->first()
            : null;
        $guide = RecruitingGuide::recommend(
            entry: $entry, card: $card, meeting: $active ?? $meetings->first(), offer: $currentOffer,
            owner: $owner, canEdit: $canEdit, contactable: $contactable,
            contactStatus: $contact?->status ?? ($contacts->contains('status', 'pending') ? 'pending' : null),
            canRequest: (bool) $contactOptions, hasPositions: $positions->isNotEmpty(), invitation: $invitation?->status,
        );

        // A Quick Apply submission alone never unlocks the rest of a portfolio.
        $picked = $entry ? $entry->portfolioProjects()->readableBy($viewer)
            ->where('portfolio_projects.user_id', $entry->user_id)->get() : collect();
        $projects = $picked->concat($profile ? PortfolioProject::readableBy($viewer)
            ->where('user_id', $profile->user_id)->latest('id')->get() : [])->unique('id');

        $badges = $entry ? CandidateCertification::forApplicants($viewer, collect([$entry->user_id])) : collect();

        return response()->view('employer.records.show', compact(
            'projects', 'picked', 'badges', 'guide', 'visitedStages', 'invitation',
            'owner', 'canEdit', 'name', 'profile', 'saved', 'entry', 'card', 'listing', 'company', 'positions',
            'contacts', 'contact', 'contactOptions', 'contactable', 'meetings', 'active', 'offers', 'currentOffer', 'hasOffer'
        ))->header('Cache-Control', 'private, no-store');
    }

    // A shortlist is private to its owner and spans companies. A position record stays within its company.
    private function positions(User $viewer, int $candidate, ?int $company): Collection
    {
        $applications = ApplicationSubmission::receivedBy($viewer)->where('user_id', $candidate)
            ->when($company, fn ($q) => $q->whereHas('listing', fn ($jobs) => $jobs->where('employer_id', $company)))
            ->with('listing.employer:id,name')->latest('id')->get(['id', 'job_listing_id'])
            ->mapWithKeys(fn ($item) => [$item->job_listing_id => [
                'listing' => $item->listing, 'type' => 'Quick Apply', 'url' => route('employer.applicants.record', $item),
            ]]);

        $cards = PipelineEntry::accessibleTo($viewer)
            ->when($company, fn ($q) => $q->where('employer_id', $company))
            ->whereHas('profile', fn ($q) => $q->where('user_id', $candidate))
            ->with('listing.employer:id,name')->latest('id')->get(['id', 'job_listing_id', 'stage'])
            ->mapWithKeys(fn ($item) => [$item->job_listing_id => [
                'listing' => $item->listing, 'type' => $item->stage->label(), 'url' => route('employer.pipeline.record', $item),
            ]]);

        return $applications->union($cards);
    }
}
