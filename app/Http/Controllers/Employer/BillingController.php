<?php

namespace App\Http\Controllers\Employer;

use App\Actions\StartPlanCheckout;
use App\Actions\SyncPlanBilling;
use App\Enums\EmployerStatus;
use App\Models\PlanBilling;
use App\Services\PlatformSignals;
use App\Services\StripeBilling;
use App\Services\StripeCheckout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use UnexpectedValueException;

final class BillingController
{
    public function __construct(private StripeBilling $stripe, private SyncPlanBilling $sync) {}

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
        $billing = $this->owned($request, $company, $reference);
        if (in_array($action, ['continue', 'resume'], true)) {
            abort_unless(StripeBilling::selling() && $request->user()->employers()
                ->whereKey($company)->where('status', EmployerStatus::Active)->exists(), 403);
        }
        if (in_array($action, ['cancel', 'resume'], true)) {
            $request->validate(['revision' => 'required|integer|min:0']);
            if ($billing->revision !== $request->integer('revision')) {
                throw ValidationException::withMessages(['plan' => 'The subscription changed. Review the current billing status.']);
            }
        }

        return $this->perform($billing, $action);
    }

    private function owned(Request $request, int $company, string $reference): PlanBilling
    {
        $request->user()->employers()->findOrFail($company);

        return PlanBilling::where('user_id', $request->user()->id)->where('employer_id', $company)
            ->where('reference', $reference)->where('live', StripeCheckout::live())->firstOrFail();
    }

    private function perform(PlanBilling $billing, string $action): RedirectResponse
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
            }

            return $return->with('notice', 'Subscription status updated. '.$billing->label().'.');
        } catch (ApiErrorException|UnexpectedValueException $error) {
            PlatformSignals::record('stripe:exception', false);

            return $return->withErrors(['billing' => 'Stripe could not confirm this request. Check the billing status before retrying.']);
        }
    }
}
