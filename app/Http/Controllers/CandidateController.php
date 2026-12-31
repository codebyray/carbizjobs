<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\SavedJob;
use App\Models\User;
use App\Services\JobRecommendations;
use App\Support\CandidateOnboarding;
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
        $follows = $user->can('job-alerts.own.view') ? $user->employerFollows()->withPublicEmployer()->latest('id')->limit(3)->get() : collect();
        $followUps = $user->can('applications.own.view')
            ? $user->applications()->active()->whereNotNull('follow_up_on')->withListing()
                ->orderBy('follow_up_on')->orderBy('id')->limit(3)->get()
            : collect();
        $facets = new JobFacets([]);

        $recommendations = $user->can('jobs.view') ? new JobRecommendations($user, $facets) : null;
        $preview = $recommendations?->preview();
        $nextGoal = $user->can('profile.own.view') ? $user->careerGoals()->whereNull('completed_on')
            ->orderByRaw('target_on is null')->orderBy('target_on')->latest('id')->first() : null;

        $setup = NoticeTopic::Onboarding->allowed($user) ? CandidateOnboarding::forUser($user) : null;

        return view('candidate.dashboard', compact('setup', 'recommendations', 'preview', 'nextGoal', 'user', 'saved', 'alerts', 'follows', 'followUps', 'facets'));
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

        $redirect = back();
        if ($request->input('return_to') === 'comparison') {
            return to_route('jobs.compare')->with('notice', SavedJob::notice($save));
        }
        if ($request->input('return_to') === 'listing') {
            $query = $kind === 'direct' ? JobListing::visible() : ExternalJob::visible();
            $redirect = redirect()->to($query->findOrFail($id)->publicUrl());
        }

        return $redirect->with('notice', SavedJob::notice($save));
    }
}
