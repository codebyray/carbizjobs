<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\SubscriptionPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SubscriptionPlanController
{
    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => SubscriptionPlan::orderByDesc('available')->orderBy('monthly_cents')->orderBy('id')->get(),
        ]);
    }

    public function form(?SubscriptionPlan $plan = null): View
    {
        return view('admin.plans.form', ['plan' => $plan ?? new SubscriptionPlan]);
    }

    public function save(Request $request, ?SubscriptionPlan $plan = null): RedirectResponse
    {
        $price = $plan?->is_free ? 'required|numeric|in:0,0.00' : 'required|numeric|decimal:0,2|between:0.50,99999.99';
        $input = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('subscription_plans')->ignore($plan?->id)],
            'revision' => 'required|integer|min:0',
            'monthly' => $price, 'annual' => $price, 'available' => 'required|boolean',
        ] + array_fill_keys(array_keys(SubscriptionPlan::LIMITS), 'required|integer|between:0,100000')
          + array_fill_keys(array_keys(SubscriptionPlan::FEATURES), 'required|boolean'));

        if ($plan?->is_free && ($input['name'] !== 'Free' || ! $request->boolean('available'))) {
            throw ValidationException::withMessages(['name' => 'Free must stay available as the default plan.']);
        }
        if (! $plan?->is_free && strcasecmp($input['name'], 'Free') === 0) {
            throw ValidationException::withMessages(['name' => 'Choose a different name for a paid plan.']);
        }

        $fields = ['name' => $input['name'], 'available' => $request->boolean('available'),
            'monthly_cents' => (int) round($input['monthly'] * 100), 'annual_cents' => (int) round($input['annual'] * 100)];
        foreach (SubscriptionPlan::LIMITS as $key => $label) {
            $fields[$key] = (int) $input[$key];
        }
        foreach (SubscriptionPlan::FEATURES as $key => $label) {
            $fields[$key] = $request->boolean($key);
        }

        DB::transaction(function () use ($plan, $request, $fields, $input) {
            $record = $plan ? SubscriptionPlan::lockForUpdate()->findOrFail($plan->id) : new SubscriptionPlan;
            if ((int) $input['revision'] !== ($record->revision ?? 0)) {
                throw ValidationException::withMessages(['revision' => 'This plan changed. Reload before saving.']);
            }
            $before = $record->only(array_keys($fields));
            if ($before === $fields) {
                return;
            }
            $record->forceFill($fields);
            $record->revision = ($record->revision ?? 0) + 1;
            $record->saveOrFail();
            $event = AdminAuditEvent::begin($request->user(), $record, $plan ? 'plan-updated' : 'plan-created');
            $event->compare($before, $fields);
            $event->finish('completed');
        }, 3);

        return to_route('admin.plans.index')->with('notice', 'Subscription plan saved.');
    }
}
