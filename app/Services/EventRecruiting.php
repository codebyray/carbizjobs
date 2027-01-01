<?php

namespace App\Services;

use App\Enums\HiringStage;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\HiringEvent;
use App\Models\PipelineEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class EventRecruiting
{
    // Attendance does not grant a profile, application or outreach permission.
    private static function cards(HiringEvent $event, User $owner, int $candidate): Builder
    {
        return PipelineEntry::accessibleTo($owner)->where('employer_id', $event->employer_id)
            ->where(fn ($q) => $q->whereHas('profile', fn ($profile) => $profile->where('user_id', $candidate))
                ->orWhereHas('submission', fn ($s) => $s->receivedBy($owner)->where('user_id', $candidate)));
    }

    private static function profiles(User $owner, int $candidate): Builder
    {
        return PipelineEntry::eligibleProfiles($owner)->where('user_id', $candidate);
    }

    public static function options(HiringEvent $event, User $owner, int $candidate): Collection
    {
        $jobs = $event->openings();
        if (! self::profiles($owner, $candidate)->exists()) {
            $jobs->where(fn ($q) => $q->whereIn('job_listings.id', self::cards($event, $owner, $candidate)->select('job_listing_id'))
                ->orWhereIn('job_listings.id', ApplicationSubmission::receivedBy($owner)->where('user_id', $candidate)->select('job_listing_id')));
        }

        return $jobs->get();
    }

    public static function link(HiringEvent $event, User $owner, int $candidate, array $input): PipelineEntry
    {
        $application = ApplicationSubmission::receivedBy($owner)->where('user_id', $candidate)->where('job_listing_id', $input['job'])->lockForUpdate()->first();
        $job = $event->openings()->whereKey($input['job'])->lockForUpdate()->firstOrFail();
        $existing = self::cards($event, $owner, $candidate)->where('job_listing_id', $job->id)->lockForUpdate()->first();
        if ($existing) {
            return $existing;
        }

        $profile = $application ? null : self::profiles($owner, $candidate)->lockForUpdate()->firstOrFail();
        // Do not create a second card around an inaccessible profile or withdrawn application.
        if (PipelineEntry::where('user_id', $owner->id)->where('job_listing_id', $job->id)
            ->where(fn ($q) => $q->whereIn('candidate_profile_id', CandidateProfile::where('user_id', $candidate)->select('id'))
                ->orWhereHas('submission', fn ($s) => $s->where('user_id', $candidate)))->exists()) {
            throw ValidationException::withMessages(['job' => 'This candidate cannot be added to that position.']);
        }
        $entry = PipelineEntry::forceCreate(['user_id' => $owner->id, 'employer_id' => $event->employer_id,
            'job_listing_id' => $job->id, 'application_submission_id' => $application?->id, 'candidate_profile_id' => $profile?->id,
            'stage' => HiringStage::from($input['stage']), 'revision' => 1]);
        $entry->record($entry->stage, actor: $owner->id);

        return $entry;
    }
}
