<?php

namespace App\Services;

use App\Enums\HiringStage;
use App\Models\ApplicationSubmission;
use App\Models\Interview;
use App\Models\JobInvitation;
use App\Models\JobOffer;
use App\Models\PipelineEntry;

final class PipelineProgress
{
    public static function invitation(JobInvitation $invite, HiringStage $stage): void
    {
        self::advance($invite->sender_id, $invite->job_listing_id, $stage, null, profile: $invite->candidate_profile_id);
    }

    public static function contacted(ApplicationSubmission $entry): void
    {
        self::advance($entry->owner_id, $entry->job_listing_id, HiringStage::Contacted, $entry->id);
    }

    public static function interested(ApplicationSubmission $entry): void
    {
        self::advance($entry->owner_id, $entry->job_listing_id, HiringStage::Interested, $entry->id);
    }

    public static function confirmed(Interview $meeting): void
    {
        self::advance($meeting->ownerId(), $meeting->job_listing_id, HiringStage::Interviewing,
            $meeting->application_submission_id, $meeting->pipeline_entry_id, $meeting->contact?->candidate_profile_id);
    }

    public static function offered(JobOffer $letter): void
    {
        self::advance($letter->owner_id, $letter->job_listing_id, HiringStage::Offer,
            $letter->application_submission_id, profile: $letter->contact?->candidate_profile_id);
    }

    // Run inside the originating transaction. An introduction alone never identifies a job.
    private static function advance(int $owner, int $job, HiringStage $next, ?int $application, ?int $entry = null, ?int $profile = null): void
    {
        if (! $application && ! $profile) {
            return;
        }

        $card = PipelineEntry::where('user_id', $owner)->where('job_listing_id', $job)
            ->where('auto_advance', true)
            ->whereHas('listing.employer', fn ($company) => $company->where('user_id', $owner)
                ->whereColumn('employers.id', 'pipeline_entries.employer_id'))
            ->when($entry, fn ($query) => $query->whereKey($entry))
            ->when($application, fn ($query) => $query->where('application_submission_id', $application),
                fn ($query) => $query->where('candidate_profile_id', $profile)->has('profile'))
            ->lockForUpdate()->first();

        if (! $card || in_array($card->stage, PipelineEntry::CLOSED, true) || $card->confirmedHire()->exists()) {
            return;
        }
        $order = HiringStage::cases();
        if (array_search($card->stage, $order, true) >= array_search($next, $order, true)) {
            return;
        }

        $card->moveTo($next, $owner, automatic: true);
        $card->revision++;
        $card->saveOrFail();
    }
}
