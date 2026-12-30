<?php

namespace App\Http\Controllers\Employer;

use App\Actions\ApplyStripePayment;
use App\Actions\RedeemPromotionCredit;
use App\Actions\StartPromotion;
use App\Enums\PromotionType;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Services\PromotionPerformance;
use App\Services\StripeCheckout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;

class OrderController
{
    public function index(Request $request): View
    {
        $input = $request->validate([
            'reports' => 'sometimes|boolean',
            'listing' => 'sometimes|integer|min:1',
            'company' => 'sometimes|integer|min:1',
        ]);
        $user = $request->user();
        $orders = $user->jobOrders()->whereNotNull('reference');
        $reports = $request->boolean('reports') || isset($input['listing']) || isset($input['company']);
        $company = $listing = null;
        if ($reports) {
            Gate::authorize('jobs.own.view');
            $company = isset($input['company']) ? $user->employers()->findOrFail($input['company']) : null;
            $jobs = $user->jobListings()->when($company, fn ($q) => $q->where('job_listings.employer_id', $company->id));
            if (isset($input['listing'])) {
                $jobs->where('job_listings.id', $input['listing']);
                $listing = (clone $jobs)->firstOrFail();
            }
            $orders->whereIn('job_listing_id', $jobs->select('job_listings.id')->toBase())
                ->whereNotNull('paid_at')->whereHas('promotion')->latest('paid_at');
        }
        $orders = $orders->with(['promotion', 'jobListing.employer'])->latest('id')->paginate(15)->withQueryString();

        return view('employer.orders.index', compact('orders', 'reports', 'listing', 'company'));
    }

    public function redeem(Request $request, JobListing $listing, PromotionType $type, RedeemPromotionCredit $redeem): RedirectResponse
    {
        Gate::authorize('promote', $listing);
        $input = $request->validate([
            'company' => 'required|integer|min:1',
            'month' => 'required|date_format:Y-m',
            'referral' => 'sometimes|integer|min:1',
            'number' => 'required_without:referral|integer|between:1,100000',
            'published' => 'required|integer',
            'days' => 'required|integer|min:0',
        ]);
        $redeem->handle($listing, $type, $input);

        return redirect()->to(route('employer.listings.show', $listing).'#upgrades')
            ->with('notice', $type->label().' applied using one promotion credit. No charge.');
    }

    public function checkout(JobListing $listing, PromotionType $type, StartPromotion $start, StripeCheckout $stripe, ApplyStripePayment $payments): RedirectResponse
    {
        Gate::authorize('promote', $listing);
        abort_unless(StripeCheckout::enabled(), 503);

        try {
            $session = $start->handle($listing, $type, $stripe);
            if ($session->status === 'open' && $session->url) {
                return redirect()->away($session->url, 303);
            }

            $order = JobOrder::where('checkout_id', $session->id)->sole();
            $payments->session($order, $session);

            return to_route('employer.orders.show', $order->reference);
        } catch (ApiErrorException $error) {
            $this->logFailure($error);

            return to_route('employer.listings.show', $listing)->withErrors([
                'checkout' => 'Stripe could not open checkout. Try the same upgrade again or check your orders.',
            ]);
        }
    }

    public function show(Request $request, JobOrder $order, StripeCheckout $stripe, ApplyStripePayment $payments): View
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        if (! $order->paid_at && ! $order->cancelled_at && $order->checkout_id && StripeCheckout::enabled()) {
            try {
                $payments->session($order, $stripe->retrieve($order));
                $order->refresh();
            } catch (ApiErrorException $error) {
                $this->logFailure($error);
                $request->session()->now('notice', 'Payment confirmation is unavailable. Please check this order again shortly.');
            }
        }

        $report = $order->paid_at && $order->promotion && $order->jobListing && Gate::allows('view', $order->jobListing)
            ? PromotionPerformance::report($order) : null;

        return view('employer.orders.show', compact('order', 'report'));
    }

    public function cancel(Request $request, JobOrder $order, StripeCheckout $stripe, ApplyStripePayment $payments): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_if($order->paid_at || $order->cancelled_at, 409);
        if ($order->checkout_id) {
            try {
                $payments->session($order, $stripe->expire($order));
            } catch (ApiErrorException $error) {
                $this->logFailure($error);

                return to_route('employer.orders.show', $order->reference)
                    ->withErrors(['checkout' => 'Could not cancel checkout. Check the current payment status.']);
            }
        } else {
            JobOrder::whereKey($order->id)->whereNull('checkout_id')->whereNull('paid_at')
                ->update(['cancelled_at' => now()]);
        }

        return to_route('employer.orders.show', $order->reference);
    }

    private function logFailure(ApiErrorException $error): void
    {
        Log::warning('Stripe checkout request failed.', ['request_id' => $error->getRequestId(), 'status' => $error->getHttpStatus()]);
    }
}
