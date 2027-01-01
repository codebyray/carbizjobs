<?php

namespace App\Services;

use App\Enums\HiringStage;
use App\Enums\ListingStatus;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\NewHire;
use App\Models\PipelineEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CompleteHire
{
    public static function review(JobOffer $offer): array
    {
        $ids = self::recipients($offer);

        return ['count' => count($ids), 'signature' => self::signature($offer, []), 'audience' => self::signature($offer, $ids)];
    }

    // Bind the optional decisions to the exact set reviewed, even when the count stays the same.
    private static function signature(JobOffer $offer, array $ids): string
    {
        $job = $offer->listing;

        return hash_hmac('sha256', json_encode([
            $offer->id, $job->id, $job->effectiveStatus(), $job->published_at, $job->updated_at, $ids,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private static function recipients(JobOffer $offer, bool $lock = false): array
    {
        $job = $offer->job_listing_id;
        $hires = PipelineEntry::where('job_listing_id', $job)->where('user_id', $offer->owner_id)->where('stage', HiringStage::Hired);
        $active = Interview::where('job_listing_id', $job)->where('active_until', '>', now());

        return ApplicationSubmission::contactable()->where('owner_id', $offer->owner_id)
            ->where('job_listing_id', $job)->where('user_id', '!=', $offer->candidate_id)
            ->whereNull('rejected_at')->whereNull('hired_at')
            ->whereNotIn('user_id', JobOffer::where('job_listing_id', $job)->where('owner_id', $offer->owner_id)
                ->undecidedOrAccepted()->select('candidate_id'))
            ->whereNotIn('id', (clone $hires)->whereNotNull('application_submission_id')->select('application_submission_id'))
            ->whereNotIn('user_id', CandidateProfile::whereIn('id', $hires->select('candidate_profile_id'))->select('user_id'))
            ->whereNotIn('id', (clone $active)->whereNotNull('application_submission_id')->select('application_submission_id'))
            ->whereNotExists($active->whereHas('contact.profile', fn ($p) => $p->whereColumn('candidate_profiles.user_id', 'application_submissions.user_id')))
            ->when($lock, fn ($q) => $q->lockForUpdate())->orderBy('id')->pluck('id')->all();
    }

    public static function record(User $viewer, int $id, string $signature, bool $close, ?string $audience): void
    {
        DB::transaction(function () use ($viewer, $id, $signature, $close, $audience) {
            // Serialize against new offers and interviews, then lock the listing against new applications.
            $owner = User::lockForUpdate()->findOrFail($viewer->id);
            $offer = JobOffer::visibleTo($owner)->where('owner_id', $owner->id)->lockForUpdate()->findOrFail($id);
            $job = JobListing::lockForUpdate()->findOrFail($offer->job_listing_id);
            $offer->setRelation('listing', $job);
            if ($offer->state() !== 'accepted' || $offer->superseded_at || $offer->hasClosedApplication()) {
                throw ValidationException::withMessages(['offer' => 'Only a current accepted offer can be confirmed once.']);
            }
            if (Interview::where('job_listing_id', $job->id)->forCandidate($offer->candidate_id)
                ->where('active_until', '>', now())->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['offer' => 'Finish or cancel the active interview before confirming this hire.']);
            }
            if ($close) {
                Gate::forUser($owner)->authorize('unpublish', $job);
                abort_unless($job->effectiveStatus() === ListingStatus::Published, 403);
            }

            $ids = $audience ? self::recipients($offer, true) : [];
            if (! hash_equals(self::signature($offer, []), $signature)
                || ($audience && (! $ids || ! hash_equals(self::signature($offer, $ids), $audience)))) {
                throw ValidationException::withMessages(['review' => 'The listing or eligible applicants changed. Review the options and confirm again.']);
            }

            $entry = ApplicationSubmission::where('owner_id', $owner->id)->where('job_listing_id', $job->id)
                ->where('user_id', $offer->candidate_id)->lockForUpdate()->first();
            $card = self::hireCandidate($offer, $entry);
            $offer->pipeline_entry_id = $card->id;
            $offer->hiring_started_at = $entry?->created_at ?? ($card->wasRecentlyCreated ? $offer->contact->created_at : $card->created_at);
            $offer->hired_at = now();
            $offer->closed_listing = $close;
            $offer->other_decisions = count($ids);
            $offer->saveOrFail();
            NewHire::forceCreate(['job_offer_id' => $offer->id]);
            if ($entry) {
                $entry->reviewed_at ??= now();
                $entry->hired_at = $offer->hired_at;
                $entry->saveOrFail();
            }
            if ($close) {
                $job->status = ListingStatus::Archived;
                $job->saveOrFail();
            }
            if ($ids) {
                self::declineOthers($offer, $ids);
            }
            $offer->sendNotice();
        }, 3);
    }

    private static function hireCandidate(JobOffer $offer, ?ApplicationSubmission $entry): PipelineEntry
    {
        $card = PipelineEntry::where('user_id', $offer->owner_id)->where('job_listing_id', $offer->job_listing_id)
            ->where(fn ($q) => $q->whereIn('candidate_profile_id', CandidateProfile::where('user_id', $offer->candidate_id)->select('id'))
                ->when($entry, fn ($query) => $query->orWhere('application_submission_id', $entry->id)))
            ->lockForUpdate()->first();
        if (! $card) {
            $card = new PipelineEntry;
            $card->user_id = $offer->owner_id;
            $card->employer_id = $offer->employer_id;
            $card->job_listing_id = $offer->job_listing_id;
            $card->candidate_profile_id = $offer->contact?->candidate_profile_id;
            $card->stage = HiringStage::Hired;
            $card->revision = 1;
        } else {
            $card->moveTo(HiringStage::Hired, $offer->owner_id);
            $card->revision++;
        }
        $card->application_submission_id = $entry?->id;
        $card->saveOrFail();
        if ($card->wasRecentlyCreated) {
            $card->record(HiringStage::Hired);
        }

        return $card;
    }

    private static function declineOthers(JobOffer $offer, array $ids): void
    {
        ApplicationSubmission::whereKey($ids)->with('candidate')->eachById(function ($entry) {
            $entry->reviewed_at ??= now();
            $entry->rejected_at = now();
            $entry->saveOrFail();
            ApplicationNotices::candidate($entry, 'rejected');
        }, 100);

        PipelineEntry::where('user_id', $offer->owner_id)->where('job_listing_id', $offer->job_listing_id)
            ->where(fn ($q) => $q->whereIn('application_submission_id', $ids)
                ->orWhereIn('candidate_profile_id', CandidateProfile::whereIn('user_id',
                    ApplicationSubmission::whereKey($ids)->select('user_id'))->select('id')))
            ->whereNotIn('stage', PipelineEntry::CLOSED)->lockForUpdate()
            ->eachById(function ($card) use ($offer) {
                $card->moveTo(HiringStage::Rejected, $offer->owner_id);
                $card->revision++;
                $card->saveOrFail();
            }, 100);
    }
}
