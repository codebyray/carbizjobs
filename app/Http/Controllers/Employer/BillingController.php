<?php

namespace App\Http\Controllers\Employer;

use App\Actions\ChangePlan;
use App\Actions\StartPlanCheckout;
use App\Actions\SyncPlanBilling;
use App\Enums\EmployerStatus;
use App\Models\PlanBilling;
use App\Services\PlatformSignals;
use App\Services\StripeBilling;
use App\Services\StripeCheckout;
use App\Services\SubscriptionHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use UnexpectedValueException;

final class BillingController
{
    public function __construct(private StripeBilling $stripe, private SyncPlanBilling $sync, private ChangePlan $plans) {}

    public function checkout(Request $request, int $company, StartPlanCheckout $start): RedirectResponse
    {
        $data = $request->validate([
            'plan' => 'required|integer|min:1', 'revision' => 'required|integer|min:1', 'interval' => 'required|in:month,year',
        ]);
        $billing = $start->reserve($request->user(), $company, $data);

        return $this->perform($billing, 'continue');
    }

    public function returned(Request $request, int $company, string $reference): RedirectResponse
    {
        return $this->perform($this->owned($request, $company, $reference), 'refresh');
    }

    public function manage(Request $request, int $company, string $reference, string $action): RedirectResponse
    {
        if (in_array($action, ['cancel', 'resume', 'change', 'undo'], true)) {
            $response = Cache::lock('plan-mutation-'.$reference, 120)
                ->get(fn () => $this->manageOwned($request, $company, $reference, $action));

            return $response ?: to_route('employer.plan', ['company' => $company])
                ->withErrors(['plan' => 'Another billing request is in progress. Check status shortly.']);
        }

        return $this->manageOwned($request, $company, $reference, $action);
    }

    private function manageOwned(Request $request, int $company, string $reference, string $action): RedirectResponse
    {
        $billing = $this->owned($request, $company, $reference);
        if (in_array($action, ['continue', 'resume', 'preview', 'change'], true)) {
            abort_unless(StripeBilling::selling() && $request->user()->employers()
                ->whereKey($company)->where('status', EmployerStatus::Active)->exists(), 403);
        }
        if (in_array($action, ['cancel', 'resume', 'preview', 'change', 'undo'], true)) {
            $request->validate(['revision' => 'required|integer|min:0']);
            if ($billing->revision !== $request->integer('revision') || ($billing->pending_change && $action !== 'undo')) {
                throw ValidationException::withMessages(['plan' => 'The subscription changed. Review the current billing status.']);
            }
        }

        if (in_array($action, ['preview', 'change', 'undo'], true)) {
            return $this->change($request, $billing, $action);
        }

        if ($action === 'cancel') {
            $request->validate(['reason' => ['nullable', 'string', Rule::in(array_keys(SubscriptionHistory::REASONS))]]);
        }

        return $this->perform($billing, $action, $action === 'cancel' ? $request->input('reason') : null);
    }

    private function change(Request $request, PlanBilling $billing, string $action): RedirectResponse
    {
        abort_unless(StripeCheckout::enabled(), 503);
        $key = 'plan_change.'.$billing->reference;
        $return = to_route('employer.plan', ['company' => $billing->employer_id]);

        try {
            if ($action === 'preview') {
                $data = $request->validate([
                    'plan' => 'required|integer|min:1', 'plan_revision' => 'required|integer|min:1',
                    'interval' => 'required|in:month,year',
                ]);
                $quote = $this->plans->preview($billing, $data);
                $request->session()->put($key, $quote);

                return $return->withFragment('change-review')->with('review_plan', $billing->reference);
            }

            if ($action === 'undo') {
                $this->plans->undo($billing);

                return $return->with('notice', $billing->pending_change ? 'Checking the change with Stripe.' : 'Subscription status updated.');
            }

            $request->validate(['quote' => 'required|uuid']);
            $quote = $request->session()->get($key);
            if (! $quote || $quote['id'] !== $request->input('quote')) {
                throw ValidationException::withMessages(['plan' => 'Preview the change again before confirming.']);
            }
            $this->plans->confirm($billing, $quote);
            $request->session()->forget($key);

            return $return->with('notice', match ($billing->pending_change['state'] ?? null) {
                'payment' => 'Complete payment in Stripe to finish changing plans.',
                'scheduled' => 'Plan change scheduled for renewal.',
                'processing' => 'Checking the change with Stripe.',
                default => $billing->entitled() ? 'Subscription updated.' : 'Check your subscription status.',
            });
        } catch (ApiErrorException|UnexpectedValueException $error) {
            PlatformSignals::record('stripe:exception', false);

            return $return->withErrors(['billing' => 'Stripe could not confirm this change. Check status before trying again.']);
        }
    }

    private function owned(Request $request, int $company, string $reference): PlanBilling
    {
        $request->user()->employers()->findOrFail($company);

        return PlanBilling::where('user_id', $request->user()->id)->where('employer_id', $company)
            ->where('reference', $reference)->where('live', StripeCheckout::live())->firstOrFail();
    }

    private function perform(PlanBilling $billing, string $action, ?string $reason = null): RedirectResponse
    {
        abort_unless(StripeCheckout::enabled(), 503);
        $return = to_route('employer.plan', ['company' => $billing->employer_id]);
        try {
            if ($action === 'portal') {
                abort_unless($billing->customer_id && $billing->subscription_id, 404);

                return redirect()->away($this->stripe->portal($billing), 303);
            }
            if ($billing->closed_at) {
                return $return->with('notice', 'This subscription or checkout has ended.');
            }
            if ($action === 'continue') {
                if ($url = $this->sync->checkout($billing)) {
                    return redirect()->away($url, 303);
                }
            } elseif ($action === 'discard') {
                abort_unless($billing->status === 'checkout', 409);
                if (! $billing->checkout_id) {
                    $this->sync->refresh($billing);
                    if (! $billing->checkout_id && ! $billing->closed_at) {
                        return $return->withErrors(['billing' => 'Checkout has not been confirmed yet. Retry or wait for the reservation to expire.']);
                    }
                }
                if ($billing->checkout_id && ! $billing->closed_at && ! $billing->subscription_id) {
                    $this->stripe->expire($billing->checkout_id);
                }
                $this->sync->refresh($billing);
            } else {
                if (in_array($action, ['cancel', 'resume'], true)) {
                    $cancel = $action === 'cancel';
                    abort_unless($billing->subscription_id && $cancel === ($billing->cancel_at === null)
                        && ($cancel || $billing->entitled()), 409);
                    $this->stripe->renewal($billing, $cancel);
                }
                $this->sync->refresh($billing);
                if ($reason && $billing->cancel_at) {
                    SubscriptionHistory::feedback($billing, $reason);
                }
            }

            return $return->with('notice', 'Subscription status updated. '.$billing->label().'.');
        } catch (ApiErrorException|UnexpectedValueException $error) {
            PlatformSignals::record('stripe:exception', false);

            return $return->withErrors(['billing' => 'Stripe could not confirm this request. Check the billing status before retrying.']);
        }
    }
}
