<?php

namespace App\Http\Controllers;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\SavedJob;
use App\Models\User;
use App\Support\JobFacets;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class CandidateController
{
    public function dashboard(Request $request): View
    {
        $user = $request->user();
        $saved = $user->can('jobs.saved.view') ? $this->savedQuery($user)->limit(4)->get() : collect();
        $alerts = $user->can('job-alerts.own.view') ? $user->jobAlerts()->latest('id')->limit(3)->get() : collect();
        $facets = new JobFacets([]);

        return view('candidate.dashboard', compact('user', 'saved', 'alerts', 'facets'));
    }

    private function savedQuery(User $user)
    {
        return $user->savedJobs()->with([
            'jobListing' => fn ($q) => $q->visible()->with('employer'),
            'externalJob' => fn ($q) => $q->visible()->with('source'),
        ])->latest('id');
    }

    public function saved(Request $request): View
    {
        $saved = $this->savedQuery($request->user())->paginate(12);

        return view('candidate.saved', compact('saved'));
    }

    public function bookmark(Request $request, string $kind, int $id): RedirectResponse
    {
        $save = $request->isMethod('put');
        SavedJob::setForCandidate($kind, $id, $save);

        $redirect = $request->input('return_to') === 'listing' ? to_route('jobs.show', [$kind, $id]) : back();

        return $redirect->with('notice', $save ? 'Job saved.' : 'Job removed from your saved list.');
    }

    public function show(Request $request, string $kind, int $id): View
    {
        $query = $kind === 'direct' ? JobListing::visible()->with('employer') : ExternalJob::visible()->with('source');
        if ($request->user()?->can(['candidate-portal', 'jobs.saved.view'])) {
            $query->withExists(['saves as is_saved' => fn ($q) => $q->where('user_id', $request->user()->id)]);
        }
        $job = $query->with('employmentType')->findOrFail($id);

        return view('candidate.job', compact('job', 'kind'));
    }
}
