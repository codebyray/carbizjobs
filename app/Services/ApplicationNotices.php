<?php

namespace App\Services;

use App\Enums\ApplicationTemplate;
use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\ApplicationSubmission;
use App\Models\User;

final class ApplicationNotices
{
    // Keep application contents and employer identity out of email and the notification table.
    public static function candidate(ApplicationSubmission $entry, string $event): void
    {
        [$title, $message] = match ($event) {
            'submitted' => ['Application submitted', 'Your application has been delivered to the employer. Open your receipt to see what you sent and track any updates.'],
            'reviewed' => ['Application reviewed', 'The hiring team has reviewed your application. You can follow its progress in Submitted applications.'],
            'invited' => ['Interview invitation', $entry->invitation->message()],
            'rejected' => ['Application update · Not selected', ApplicationTemplate::Rejection->message()],
        };

        NoticeCenter::send($entry->candidate, NoticeTopic::ApplicationUpdates, $title,
            "Application #{$entry->id} · ".$message, 'candidate.submissions.show', ['id' => $entry->id],
            "{$entry->id}:{$event}", ['id' => $entry->id, 'event' => $event]);
    }

    public static function employer(ApplicationSubmission $entry, string $event): void
    {
        [$title, $message] = match ($event) {
            'submitted' => ['New Quick Apply submission', 'Open your applicant inbox to review the application.'],
            'withdrawn' => ['Application withdrawn', 'The candidate withdrew this application. Any interview scheduled through this application is cancelled. Remove it from your calendar.'],
            'replied' => $entry->interview_reply === 'interested'
                ? ['Candidate interested in interviewing', 'Open the application to offer interview times. No meeting has been booked.']
                : ['Interview invitation declined', 'The candidate declined your invitation. No scheduling is needed.'],
        };

        NoticeCenter::send($entry->owner, NoticeTopic::ApplicantActivity, $title,
            "Application #{$entry->id} · ".$message, 'employer.applicants.index',
            $event === 'withdrawn' ? [] : ['application' => $entry->id],
            "{$entry->id}:{$event}", ['id' => $entry->id, 'event' => $event]);
    }

    public static function current(User $user, NoticeTopic $topic, array $context, bool $forDelivery): bool
    {
        $query = ApplicationSubmission::whereKey($context['id']);
        $event = $context['event'];
        if ($topic === NoticeTopic::ApplicationUpdates) {
            $query->where('user_id', $user->id);
        } elseif ($event === 'withdrawn') {
            return $query->where('owner_id', $user->id)->whereNotNull('withdrawn_at')
                ->whereHas('listing.employer', fn ($company) => $company->where('user_id', $user->id)->where('status', EmployerStatus::Active))->exists();
        } else {
            $query->receivedBy($user);
        }

        if (! $forDelivery) {
            return $query->exists();
        }

        // A queued invitation or reply can become obsolete before the worker runs.
        $query->contactable()->whereNull('hired_at');

        return match ($event) {
            'submitted' => $query->exists(),
            'reviewed' => $query->whereNull('invited_at')->whereNull('rejected_at')->exists(),
            'invited' => $query->whereNotNull('invited_at')->whereNull('replied_at')->whereNull('rejected_at')->exists(),
            'replied' => $query->whereNotNull('replied_at')->whereNull('rejected_at')->doesntHave('latestInterview')->exists(),
            'rejected' => $query->whereNotNull('rejected_at')->exists(),
            default => false,
        };
    }
}
