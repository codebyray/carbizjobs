<?php

namespace App\Http\Controllers\Employer;

use App\Models\SubscriptionPlan;
use App\Services\CompanyEntitlements;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PlanController
{
    public function __invoke(Request $request): View
    {
        $input = $request->validate(['company' => 'nullable|integer|min:1']);
        $companies = $request->user()->employers()->orderBy('name')->orderBy('id')->get();
        $company = isset($input['company']) ? $companies->find($input['company']) ?? abort(404) : $companies->first();

        return view('employer.plan', [
            'companies' => $companies, 'company' => $company,
            'access' => $company ? new CompanyEntitlements($company) : null,
            'plans' => SubscriptionPlan::catalog()->get(),
        ]);
    }
}
