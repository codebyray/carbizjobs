<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\PlanBilling;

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

    public static function billing(PlanBilling $bill): void
    {
        $company = Employer::where('user_id', $bill->user_id)->find($bill->employer_id);
        if (! $company) {
            return;
        }

        [$title, $message] = match (true) {
            $bill->closed_at !== null => ['Subscription ended', 'Your company is back on the Free plan.'],
            ! $bill->entitled() => ['Check your subscription payment', 'Review the latest invoice and payment method in Plan and usage.'],
            $bill->cancel_at !== null => ['Subscription cancellation scheduled', 'Access ends on '.$bill->cancel_at->format('M j, Y · H:i T').'.'],
            $bill->wasChanged('cancel_at') => ['Automatic renewal resumed', 'Your subscription will renew at '.$bill->rate().'.'],
            default => ['Subscription payment confirmed', 'Your next renewal is on '.$bill->paid_until->format('M j, Y').' at '.$bill->rate().'.'],
        };

        NoticeCenter::send($company->user, NoticeTopic::Billing, $title, ($bill->live ? '' : 'Test mode · ').$company->name.' · '.$bill->plan_name.'. '.$message,
            'employer.plan', ['company' => $company->id], 'billing-'.$bill->id.'-'.$bill->revision, $bill->only(['id', 'revision']));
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
