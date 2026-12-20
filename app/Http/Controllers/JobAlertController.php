<?php

namespace App\Http\Controllers;

use App\Models\JobAlert;
use App\Support\JobFacets;
use App\Support\JobLocation;
use App\Support\JobSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class JobAlertController
{
    public function index(Request $request): View
    {
        $alerts = $request->user()->jobAlerts()->latest('id')->paginate(10);

        return view('candidate.alerts', ['alerts' => $alerts, 'facets' => new JobFacets([])]);
    }

    public function form(Request $request, ?int $id = null): View
    {
        $alert = $id !== null ? $request->user()->jobAlerts()->findOrFail($id) : new JobAlert;
        $filters = $alert->filters ?? JobSearch::criteria($request->query());
        $facets = new JobFacets($filters);

        return view('candidate.form', [
            'alert' => $alert, 'filters' => $filters, 'facets' => $facets, 'distances' => JobLocation::DISTANCES,
            'suggested' => str(JobSearch::describe($filters, $facets))->limit(78)->toString(),
        ]);
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:100', 'not_regex:/[\r\n]/'],
            'frequency' => ['required', 'in:daily,weekly'],
        ]);
        $filters = JobSearch::criteria($request->all());
        DB::transaction(function () use ($request, $values, $filters, $id) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $alert = $id !== null ? $user->jobAlerts()->lockForUpdate()->findOrFail($id) : $user->jobAlerts()->make(['is_enabled' => true]);
            foreach ($user->jobAlerts()->get() as $other) {
                if (! $alert->is($other) && $other->filters == $filters) {
                    throw ValidationException::withMessages(['name' => 'You already have an alert for this search. Edit the existing alert to change its frequency.']);
                }
            }
            $restart = ! $alert->exists || $alert->filters != $filters;
            $alert->fill($values + ['filters' => $filters]);
            if ($restart) {
                $alert->startWindow();
            } elseif ($alert->is_enabled && $alert->isDirty('frequency')) {
                $alert->next_check_at = ($alert->last_checked_at ?? now())->addDays($alert->frequency === 'daily' ? 1 : 7);
            }
            $alert->save();
        });

        return to_route('candidate.alerts.index')->with('notice', $id ? 'Alert updated.' : 'Alert created. Manage delivery in notification preferences.');
    }

    public function status(Request $request, int $id): RedirectResponse
    {
        $enabled = $request->validate(['enabled' => 'required|boolean'])['enabled'];
        $alert = $request->user()->jobAlerts()->findOrFail($id);
        if ($alert->is_enabled !== (bool) $enabled) {
            $alert->is_enabled = $enabled;
            $alert->startWindow();
            $alert->save();
        }

        return back()->with('notice', $enabled ? 'Alert resumed.' : 'Alert paused.');
    }

    public function delete(Request $request, int $id): RedirectResponse
    {
        $request->user()->jobAlerts()->findOrFail($id)->delete();

        return to_route('candidate.alerts.index')->with('notice', 'Alert deleted.');
    }

    public function unsubscribe(Request $request, JobAlert $alert): View
    {
        if ($request->isMethod('post')) {
            $alert->is_enabled = false;
            $alert->next_check_at = null;
            $alert->save();
        }

        return view('candidate.unsubscribe', ['paused' => ! $alert->is_enabled, 'following' => $alert->employer_id !== null]);
    }
}
