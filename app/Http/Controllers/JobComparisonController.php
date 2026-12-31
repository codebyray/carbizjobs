<?php

namespace App\Http\Controllers;

use App\Services\JobComparison;
use App\Support\JobLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class JobComparisonController
{
    public function show(Request $request): View
    {
        $keys = session('comparison.jobs', []);
        $jobs = JobComparison::listings($keys, details: true);
        if (count($keys) !== $jobs->count()) {
            session()->put('comparison.jobs', $jobs->keys()->all());
            if ($jobs->isEmpty()) {
                session()->forget('comparison.origin');
            }
            session()->now('notice', 'Unavailable jobs were removed from your comparison.');
        }

        $origin = session('comparison.origin');
        if ($origin === null && $request->user()?->can(['candidate-portal', 'jobs.view'])) {
            $origin = $request->user()->recommendation_preferences['location'] ?? '';
        }
        $area = new JobLocation($origin ?? '', JobLocation::DEFAULT_MILES);

        return view('candidate.compare', [
            'jobs' => $jobs, 'origin' => $origin, 'measured' => $area->hasDistance(),
            'groups' => JobComparison::rows($jobs, $area),
        ]);
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $input = $request->validate([
            'action' => ['required', 'string', 'in:add,remove,clear'],
            'key' => ['required_unless:action,clear', 'string', 'regex:/^(direct|partner)-[1-9][0-9]{0,17}$/D'],
            'origin' => ['nullable', 'string', 'max:100'],
        ]);
        $action = $input['action'];
        $keys = session('comparison.jobs', []);
        $key = $input['key'] ?? null;
        $add = $action === 'add';
        $error = false;
        if ($action === 'clear') {
            $keys = [];
        } elseif ($add) {
            $keys[] = $key;
        } else {
            $keys = array_diff($keys, [$key]);
        }

        // Recheck every selection before enforcing the limit so a closed job never takes up a slot.
        $jobs = JobComparison::listings(array_unique($keys));
        if ($add && ! $jobs->has($key)) {
            $error = true;
            $message = 'This job is no longer available.';
        } elseif ($jobs->count() > JobComparison::LIMIT) {
            $jobs->forget($key);
            $error = true;
            $message = 'Compare up to three jobs. Remove one to add another.';
        } else {
            $message = match ($action) {
                'add' => 'Job added to comparison.',
                'remove' => 'Job removed from comparison.',
                'clear' => 'Comparison cleared.',
            };
            if ($add && filled($input['origin'] ?? null) && ! session()->has('comparison.origin')) {
                session()->put('comparison.origin', $input['origin']);
            }
        }
        session()->put('comparison.jobs', $jobs->keys()->all());
        if ($jobs->isEmpty()) {
            session()->forget('comparison.origin');
        }

        if ($request->expectsJson()) {
            return response()->json(['items' => JobComparison::choices($jobs), 'message' => $message, 'error' => $error], $error ? 422 : 200);
        }

        return to_route('jobs.compare')->with('notice', $message);
    }

    public function location(Request $request): RedirectResponse
    {
        $origin = $request->validate(['origin' => ['nullable', 'string', 'max:100']])['origin'] ?? '';
        if ($origin !== '' && ! (new JobLocation($origin, JobLocation::DEFAULT_MILES))->hasDistance()) {
            return to_route('jobs.compare')->withInput(['origin' => $origin])
                ->withErrors(['origin' => 'Enter a ZIP code or a city and state with a known location.']);
        }

        session()->put('comparison.origin', $origin);

        return to_route('jobs.compare')->with('notice', $origin === '' ? 'Distance cleared.' : 'Distances updated.');
    }
}
