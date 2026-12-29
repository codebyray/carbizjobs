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
            ($bill->pending_change['state'] ?? null) === 'payment' => ['Complete your plan change', 'Pay the open invoice in Stripe to start '.$bill->pending_change['name'].'. Your current plan is unchanged.'],
            ($bill->pending_change['state'] ?? null) === 'scheduled' => ['Plan change scheduled', $bill->pending_change['name'].' starts on '.$bill->paid_until->format('M j, Y').' at '.$bill->changeRate().'.'],
            $bill->wasChanged('price_id') && $bill->checkout_plan_id => ['Plan change confirmed', 'Your new rate is '.$bill->rate().'. Your next renewal is on '.$bill->paid_until->format('M j, Y').'.'],
            $bill->wasChanged('pending_change') => ['Plan change removed', 'Your current subscription continues at '.$bill->rate().'.'],
            $bill->wasChanged('payment_failed_at') => ['Subscription payment recovered', 'Paid access is active again. Your next renewal is on '.$bill->paid_until->format('M j, Y').'.'],
            $bill->wasChanged('cancel_at') => ['Automatic renewal resumed', 'Your subscription will renew at '.$bill->rate().'.'],
            default => ['Subscription payment confirmed', 'Your next renewal is on '.$bill->paid_until->format('M j, Y').' at '.$bill->rate().'.'],
        };

        NoticeCenter::send($company->user, NoticeTopic::Billing, $title, ($bill->live ? '' : 'Test mode · ').$company->name.' · '.$bill->plan_name.'. '.$message,
            'employer.plan', ['company' => $company->id], 'billing-'.$bill->id.'-'.$bill->revision, $bill->only(['id', 'revision']));
    }

    public static function billingReminders(bool $preview): int
    {
        $count = 0;
        $bills = PlanBilling::whereNull('closed_at')->whereNull('cancel_at')->whereNotNull('subscription_id')
            ->where('live', app()->isProduction())
            ->where(fn ($query) => $query
                ->where(fn ($renew) => $renew->where('status', 'active')
                    ->where('paid_until', '>', now())->where('paid_until', '<=', now()->addDays(7)))
                ->orWhere(fn ($failed) => $failed->whereIn('status', ['past_due', 'unpaid', 'incomplete'])
                    ->where('payment_failed_at', '<=', now()->subDay())));

        foreach ($bills->lazyById(100) as $bill) {
            $company = Employer::where('user_id', $bill->user_id)->find($bill->employer_id);
            if (! $company) {
                continue;
            }
            if ($bill->payment_failed_at) {
                $event = 'recovery-'.$bill->payment_failed_at->timestamp;
                $title = 'Subscription payment still needed';
                $message = 'Open Plan and usage to update your payment method and pay the outstanding invoice in Stripe.';
            } elseif ($bill->entitled() && (! $bill->pending_change || $bill->pending_change['state'] === 'scheduled')) {
                $event = 'renewal-'.$bill->paid_until->timestamp;
                $title = 'Upcoming subscription renewal';
                $name = $bill->pending_change['name'] ?? $bill->plan_name;
                $message = $name.' renews on '.$bill->paid_until->format('M j, Y · H:i T').' at '.($bill->changeRate() ?? $bill->rate()).'. Review billing or cancel before renewal in Plan and usage.';
            } else {
                continue;
            }

            if ($preview || NoticeCenter::send($company->user, NoticeTopic::Billing, $title,
                ($bill->live ? '' : 'Test mode · ').$company->name.' · '.$message,
                'employer.plan', ['company' => $company->id], 'billing-'.$bill->id.'-'.$event, $bill->only(['id', 'revision']))) {
                $count++;
            }
        }

        return $count;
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
