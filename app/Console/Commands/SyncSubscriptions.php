<?php

namespace App\Console\Commands;

use App\Actions\SyncPlanBilling;
use App\Models\PlanBilling;
use App\Services\PlatformSignals;
use App\Services\StripeCheckout;
use Illuminate\Console\Command;
use Stripe\Exception\ApiErrorException;
use UnexpectedValueException;

final class SyncSubscriptions extends Command
{
    protected $signature = 'plans:sync {--all : Refresh all open subscriptions}';

    protected $description = 'Reconcile expired checkouts, delayed renewals and missed Stripe subscription events';

    public function handle(SyncPlanBilling $sync): int
    {
        if (! StripeCheckout::enabled()) {
            $this->info('Stripe is disabled.');

            return self::SUCCESS;
        }
        $failed = 0;
        $records = PlanBilling::whereNull('closed_at')->where('live', StripeCheckout::live())
            ->unless($this->option('all'), fn ($query) => $query->where(function ($q) {
                $q->where(fn ($pending) => $pending->whereNull('subscription_id')->where('checkout_expires_at', '<=', now()))
                    ->orWhere(fn ($ongoing) => $ongoing->whereNotNull('subscription_id')->where(function ($due) {
                        $due->where('synced_at', '<=', now()->subDay())
                            ->orWhere(fn ($recent) => $recent->where('synced_at', '<=', now()->subMinutes(15))
                                ->where(fn ($period) => $period->whereNull('paid_until')->orWhere('paid_until', '<=', now())
                                    ->orWhereNotNull('payment_failed_at')
                                    ->orWhereIn('pending_change->state', ['processing', 'payment'])
                                    ->orWhere('cancel_at', '<=', now())));
                    }));
            }));
        foreach ($records->lazyById(100) as $billing) {
            try {
                $sync->refresh($billing);
            } catch (ApiErrorException|UnexpectedValueException $error) {
                $failed++;
                $this->error('Reconciliation failed for billing record #'.$billing->id);
                PlatformSignals::record('stripe:exception', false);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
