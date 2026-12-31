<?php

namespace App\Console\Commands;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Models\CandidateCertification;
use App\Models\EmployerProspect;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\JobPromotion;
use App\Services\BoardNotices;
use App\Services\NoticeCenter;
use Illuminate\Console\Command;

final class SendReminders extends Command
{
    protected $signature = 'notifications:remind {--dry-run : Count eligible events without writing notifications}';

    protected $description = 'Send certification reminders, prospect and application follow-ups and notify employers about deadlines, expired placements and billing';

    public function handle(): int
    {
        $now = now();
        $count = 0;
        $preview = $this->option('dry-run');
        foreach ([7 => 'Job expires in 7 days', 1 => 'Job expires within 24 hours', 0 => 'Job expired'] as $days => $title) {
            JobListing::where('status', ListingStatus::Published)->where('published_at', '<=', $now)
                ->whereHas('employer', fn ($q) => $q->where('status', EmployerStatus::Active))
                ->where('expires_at', '>', $now->addDays($days - 1))->where('expires_at', '<=', $now->addDays($days))
                ->with('employer.user')->eachById(function (JobListing $job) use ($days, $title, $preview, &$count) {
                    if ($job->previewOnly()) {
                        return;
                    }
                    $message = $job->title.($days ? ' closes on '.$job->expires_at->format('M j, Y · g:i A T').'.' : ' is no longer on the board. Still hiring? Renew for another '.JobListing::termDays().' days free.');
                    if ($job->auto_renew) {
                        if (! $days) {
                            // The maintenance task reports the actual outcome.
                            return;
                        }
                        $message .= ' Automatic renewal is on. Turn it off if you have filled the role.';
                    } elseif (! $days && $job->employer_feed_id) {
                        $message = $job->title.' expired. Review the opening in your job feed.';
                    }
                    if ($preview || NoticeCenter::send($job->employer->user, NoticeTopic::Expiration, $title, $message, 'employer.listings.show', [$job->id],
                        'term-'.$job->id.'-'.$job->expires_at->timestamp.'-'.$days, ['term' => $job->expires_at->timestamp])) {
                        $count++;
                    }
                });
        }

        JobPromotion::whereNull('revoked_at')->where('ends_at', '>', $now->subDay())->where('ends_at', '<=', $now)
            ->whereHas('order', fn ($q) => $q->where('duration_days', '>', 0)->whereNotNull('reference')->whereNull('refunded_at')
                ->whereNull('cancelled_at')->whereNotNull('paid_at'))
            ->with(['order.user', 'order.jobListing'])->eachById(function (JobPromotion $promo) use ($preview, &$count) {
                $order = $promo->order;
                if (! $order->jobListing || $order->jobListing->previewOnly()) {
                    return;
                }
                if ($preview || NoticeCenter::send($order->user, NoticeTopic::Upgrades, 'Paid placement ended',
                    $order->type->label().' placement for '.$order->jobListing->title.' has ended.', 'employer.orders.show', [$order->reference], 'ended-'.$promo->id)) {
                    $count++;
                }
            });

        $count += CandidateCertification::sendReminders($preview);
        $count += EmployerProspect::remind($preview);
        $count += JobApplication::sendReminders($preview);
        $count += BoardNotices::billingReminders($preview);

        $this->info($count.($preview ? ' eligible events.' : ' new reminders.'));

        return self::SUCCESS;
    }
}
