<?php

namespace App\Jobs;

use App\Enums\NoticeTopic;
use App\Notifications\PortalNotice;
use App\Services\AdminDigest;
use App\Services\ApplicantReminders;
use App\Services\CandidateInsights;
use App\Services\CareerDigest;
use App\Services\EmployerDigest;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\DatabaseNotification;
use Throwable;

class DeliverNotice implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public int $uniqueFor = 3600;

    public function __construct(public string $noticeId) {}

    public function uniqueId(): string
    {
        return $this->noticeId;
    }

    public function handle(): void
    {
        $notice = DatabaseNotification::with('notifiable')->where('mail_status', 'pending')->find($this->noticeId);
        if (! $notice) {
            return;
        }
        $user = $notice->notifiable;
        $topic = NoticeTopic::tryFrom($notice->topic);
        if (! $user || ! $topic?->allowed($user) || ! $topic->enabled($user, 'mail')) {
            $notice->update(['mail_status' => 'skipped']);

            return;
        }

        $details = $notice->data;
        if ($topic === NoticeTopic::JobSearchDigest) {
            $week = CandidateInsights::lastWeek();
            if ($details['parameters']['week'] !== $week->toDateString() || ! ($summary = CandidateInsights::summary($user, $week))) {
                $notice->update(['mail_status' => 'skipped']);

                return;
            }
            $details['message'] = $summary;
        } elseif ($topic === NoticeTopic::CareerDigest) {
            $month = CareerDigest::month();
            if ($details['context']['month'] !== $month->toDateString() || ! ($summary = CareerDigest::summary($user, $month))) {
                $notice->update(['mail_status' => 'skipped']);

                return;
            }
            $details['message'] = $summary;
        } elseif ($topic === NoticeTopic::RecruitingDigest) {
            if ($details['context']['week'] !== ApplicantReminders::week() || ! ($summary = app(ApplicantReminders::class)->summary($user))) {
                $notice->update(['mail_status' => 'skipped']);

                return;
            }
            $details['message'] = $summary;
        } elseif ($topic === NoticeTopic::AdminDigest) {
            $week = CarbonImmutable::parse($details['parameters']['week'], 'UTC');
            if (! $week->equalTo(AdminDigest::latestWeek())) {
                $notice->update(['mail_status' => 'skipped']);

                return;
            }
            $details['digest'] = (new AdminDigest($week))->report($user);
        } elseif ($topic === NoticeTopic::WeeklyPerformance) {
            $week = CarbonImmutable::parse($details['parameters']['week'], 'UTC');
            $details['digest'] = (new EmployerDigest($user, $week))->report();
        }
        $message = new PortalNotice($topic, $details);
        if (! $message->isActionable($user, forDelivery: true) || ($topic === NoticeTopic::WeeklyPerformance && ! $details['digest'])) {
            $notice->update(['mail_status' => 'skipped']);

            return;
        }
        $user->notifyNow($message);
        $notice->update(['mail_status' => 'sent']);
    }

    public function failed(?Throwable $exception): void
    {
        DatabaseNotification::whereKey($this->noticeId)->where('mail_status', 'pending')->update(['mail_status' => 'failed']);
    }
}
