<?php

namespace App\Http\Controllers;

use App\Enums\PromotionType;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Services\ConversionVisits;
use App\Services\StripeBilling;
use App\Services\StripeCheckout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class PricingController
{
    public function __invoke(Request $request): View
    {
        rescue(fn () => ConversionVisits::pricing($request));
        $user = $request->user();
        $plans = SubscriptionPlan::catalog()->get();
        $features = SubscriptionPlan::FEATURES;
        if (! PlatformSetting::option('candidate_directory')) {
            unset($features['advanced_search']);
        }

        return view('pricing', [
            'plans' => $plans,
            'hasPaid' => $plans->contains('is_free', false),
            'days' => JobListing::termDays(),
            'promotions' => PlatformSetting::option('paid_upgrades') ? PromotionType::cases() : [],
            'features' => $features,
            'enforced' => PlatformSetting::option('enforce_plans'),
            'selling' => StripeBilling::selling(),
            'checkout' => StripeCheckout::enabled(),
            'testMode' => StripeCheckout::enabled() && ! StripeCheckout::live(),
            'posting' => PlatformSetting::option('posting'),
            'register' => ! $user && PlatformSetting::option('employer_registration'),
            'canPost' => $user?->can(['employer-portal', 'jobs.own.create']),
            'canReview' => $user?->can(['employer-portal', 'subscription.own.view', 'company.own.view']),
        ]);
    }

    public function engagement(Request $request): Response
    {
        $input = $request->validate(['action' => ['required', Rule::in(ConversionVisits::ACTIONS)]]);
        ConversionVisits::engage($request, $input['action']);

        return response()->noContent();
    }
}
