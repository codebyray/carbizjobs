<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;

final class BoardNotices
{
    public static function companySubmitted(Employer $company): void
    {
        NoticeCenter::admins(NoticeTopic::CompanyQueue, 'Company awaiting approval', $company->name.' is ready for review.',
            'admin.companies.show', [$company->id], $company->user_id);
    }

    public static function submitted(JobListing $job): void
    {
        NoticeCenter::send($job->employer->user, NoticeTopic::Listings, 'Job submitted for review',
            $job->title.' is in review. Your free '.JobListing::termDays().' days start when the job is published.', 'employer.listings.show', [$job->id]);
        NoticeCenter::admins(NoticeTopic::JobQueue, 'Job awaiting review', $job->title.' is ready for review.',
            'admin.listings.show', [$job->id], $job->employer->user_id);
    }

    public static function reviewed(Employer $company, ?JobListing $job, string $action): void
    {
        if ($job) {
            $title = match ($action) {
                'publish' => 'Job approved and published',
                'reject' => 'Job needs changes',
                'close' => 'Job closed by a reviewer',
            };
            $details = $action === 'publish' ? ' Your free listing runs through '.$job->expires_at->format('M j, Y').'.' : ' Open your listing for feedback.';
            NoticeCenter::send($company->user, NoticeTopic::Listings, $title, $job->title.'.'.$details,
                'employer.listings.show', [$job->id]);

            return;
        }
        $title = match ($action) {
            'approve' => 'Company approved',
            'reject' => 'Company needs changes',
            'suspend' => 'Company suspended',
            'reinstate' => 'Company reinstated',
        };
        NoticeCenter::send($company->user, NoticeTopic::Companies, $title, $company->name.'. Check your company profile for details.',
            'employer.companies.index');
    }

    public static function paid(JobOrder $order): void
    {
        $review = filled($order->review_reason);
        $message = $order->type->label().' · '.$order->amount().' paid. Order '.$order->reference.'.';
        $message .= $review ? ' We’re reviewing this payment before applying the upgrade.' : ' Your upgrade was applied.';
        NoticeCenter::send($order->user, NoticeTopic::Upgrades, $review ? 'Payment received for review' : 'Upgrade payment receipt',
            $message, 'employer.orders.show', [$order->reference], 'paid-'.$order->id);
        if ($review) {
            NoticeCenter::admins(NoticeTopic::Payments, 'Payment needs review', 'Check order '.$order->reference.' before applying an upgrade or issuing a refund.', 'admin.orders.index');
        }
    }

    public static function refunded(JobOrder $order): void
    {
        $amount = '$'.number_format($order->refunded_cents / 100, 2).' '.$order->currency;
        NoticeCenter::send($order->user, NoticeTopic::Upgrades, $order->refunded_at ? 'Upgrade refunded' : 'Partial upgrade refund',
            $order->type->label().' · Total refunded for order '.$order->reference.' is '.$amount.'.',
            'employer.orders.show', [$order->reference], 'refund-'.$order->id.'-'.$order->refunded_cents);
    }
}
