<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EmployerStatus;
use App\Models\AdminAuditEvent;
use App\Models\CompanySubscription;
use App\Models\Employer;
use App\Models\SubscriptionPlan;
use App\Services\CompanyEntitlements;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CompanySubscriptionController
{
    public function index(Request $request): View
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $search = $request->string('q')->trim()->toString();
        $companies = Employer::when($search !== '', fn ($q) => $q->whereLike('name', "%$search%"))
            ->with(['openBilling.plan', 'planGrants' => fn ($q) => $q->current()->with('plan')])
            ->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        return view('admin.plans.companies', compact('companies', 'search'));
    }

    public function show(Employer $company): View
    {
        return view('admin.plans.company', [
            'company' => $company, 'access' => new CompanyEntitlements($company),
            'plans' => SubscriptionPlan::catalog()->where('is_free', false)->get(),
            'history' => $company->planGrants()->with('plan')->latest('id')->paginate(10),
        ]);
    }

    public function update(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:grant,revoke', 'current' => 'required|integer|min:0',
            'plan' => 'required_if:action,grant|prohibited_if:action,revoke|integer|min:1',
            'through' => 'prohibited_if:action,revoke|nullable|date_format:Y-m-d|after_or_equal:today|before:2100-01-01',
            'reason' => 'required|string|max:500',
        ]);
        $grant = $data['action'] === 'grant';

        DB::transaction(function () use ($request, $company, $grant, $data) {
            $business = Employer::lockForUpdate()->findOrFail($company);
            $current = $business->planGrants()->current()->lockForUpdate()->first();
            if (($current?->id ?? 0) !== (int) $data['current'] || (! $grant && ! $current)) {
                throw ValidationException::withMessages(['current' => 'Company access changed. Review the current plan and try again.']);
            }
            $next = null;
            if ($grant) {
                if ($business->openBilling()->exists()) {
                    throw ValidationException::withMessages(['company' => 'Resolve the existing checkout or subscription before granting complimentary access.']);
                }
                if ($business->status !== EmployerStatus::Active) {
                    throw ValidationException::withMessages(['company' => 'Only approved companies can receive complimentary access.']);
                }
                $plan = SubscriptionPlan::catalog()->where('is_free', false)->lockForUpdate()->find($data['plan']);
                if (! $plan) {
                    throw ValidationException::withMessages(['plan' => 'Select an available paid plan.']);
                }
                $next = new CompanySubscription;
                $next->plan()->associate($plan);
                $next->granted_by = $request->user()->id;
                $next->starts_at = now();
                $next->ends_at = $request->date('through', 'Y-m-d', 'UTC')?->startOfDay()->addDay();
                if ($current && $current->subscription_plan_id === $plan->id && $current->ends_at == $next->ends_at) {
                    throw ValidationException::withMessages(['plan' => 'This company already has that plan and expiration.']);
                }
            }
            if ($current) {
                $current->revoked_at = now();
                $current->saveOrFail();
            }
            if ($next) {
                $next->employer_id = $business->id;
                $next->saveOrFail();
            }
            $event = AdminAuditEvent::begin($request->user(), $business, $grant ? 'plan-granted' : 'plan-revoked');
            $event->comment = $data['reason'];
            $event->compare(
                ['plan' => $current?->plan->name ?? 'Free', 'through' => $current?->lastAccessDay()],
                ['plan' => $next?->plan->name ?? 'Free', 'through' => $next?->lastAccessDay()]
            );
            $event->finish('completed');
        }, 3);

        return to_route('admin.plans.company', $company)->with('notice', $grant ? 'Complimentary access granted.' : 'Company returned to Free.');
    }
}
