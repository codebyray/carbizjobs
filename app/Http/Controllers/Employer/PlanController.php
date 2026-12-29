<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Models\PlanBilling;
use App\Models\SubscriptionPlan;
use App\Services\CompanyEntitlements;
use App\Services\StripeBilling;
use App\Services\StripeCheckout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PlanController
{
    public function __invoke(Request $request): View
    {
        $input = $request->validate(['company' => 'nullable|integer|min:1']);
        $companies = $request->user()->employers()->orderBy('name')->orderBy('id')->get();
        $company = isset($input['company']) ? $companies->find($input['company']) ?? abort(404) : $companies->first();

        $access = $company ? new CompanyEntitlements($company) : null;
        $billing = $access?->billing;
        $manage = $company && $request->user()->can('subscription.own.update') && StripeCheckout::enabled()
            && (! $billing || ($billing->user_id === $request->user()->id && $billing->live === StripeCheckout::live()));
        $selling = $manage && StripeBilling::selling() && $company->status === EmployerStatus::Active;
        $history = $manage && ! $billing?->subscription_id ? PlanBilling::where('employer_id', $company->id)
            ->where('user_id', $request->user()->id)->where('live', StripeCheckout::live())
            ->whereNotNull('subscription_id')->latest('id')->first() : null;

        return view('employer.plan', [
            'companies' => $companies, 'company' => $company,
            'access' => $access, 'billing' => $billing, 'manage' => $manage, 'selling' => $selling, 'history' => $history,
            'quote' => $selling && $billing?->canChange() && $request->session()->get('review_plan') === $billing->reference
                ? $request->session()->get('plan_change.'.$billing->reference) : null,
            'plans' => SubscriptionPlan::catalog()->get(),
        ]);
    }
}
