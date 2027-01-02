<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\ExternalJob;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\SavedJob;
use App\Models\User;
use App\Services\ApplicationPerformance;
use App\Services\CandidateActions;
use App\Services\CandidateDashboard;
use App\Services\CandidateInsights;
use App\Services\JobRecommendations;
use App\Support\CandidateOnboarding;
use App\Support\JobFacets;
use Carbon\CarbonImmutable;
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
        $activity = app(CandidateDashboard::class)->activity($user);
        $facets = new JobFacets([]);

        $recommendations = $user->can('jobs.view') ? new JobRecommendations($user, $facets) : null;
        $preview = $recommendations?->preview();
        $nextGoal = $user->can('profile.own.view') ? $user->careerGoals()->whereNull('completed_on')
            ->orderByRaw('target_on is null')->orderBy('target_on')->latest('id')->first() : null;

        $setup = NoticeTopic::Onboarding->allowed($user) ? CandidateOnboarding::forUser($user) : null;

        return view('candidate.dashboard', compact('setup', 'recommendations', 'preview', 'nextGoal', 'user', 'saved', 'alerts', 'follows', 'activity', 'facets'));
    }

    public function readiness(Request $request, ApplicationPerformance $performance): View
    {
        $request->validate(['days' => 'sometimes|required|integer|in:7,30,90']);

        return view('candidate.application-readiness', $performance->report($request->user(), $request->integer('days', 30)));
    }

    public function insights(Request $request): View
    {
        $lastWeek = CandidateInsights::lastWeek();
        $request->validate([
            'days' => 'sometimes|required|integer|in:7,30,90|prohibits:week',
            'week' => ['sometimes', 'bail', 'required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.$lastWeek->toDateString(),
                function ($attribute, $value, $fail) {
                    if (! CarbonImmutable::parse($value, JobApplication::TIMEZONE)->isMonday()) {
                        $fail('Choose a week starting on Monday.');
                    }
                }],
        ]);
        $week = $request->filled('week') ? CarbonImmutable::parse($request->input('week'), JobApplication::TIMEZONE) : null;
        $topic = NoticeTopic::JobSearchDigest;

        return view('candidate.insights', CandidateInsights::report($request->user(), $request->integer('days', 30), $week)
            + compact('lastWeek', 'topic'));
    }

    public function actions(Request $request, CandidateActions $actions): View
    {
        $request->validate([
            'kind' => 'nullable|in:'.implode(',', array_keys(CandidateActions::FILTERS)),
            'page' => 'sometimes|integer|min:1|max:100000',
        ]);

        return view('candidate.actions.index', $actions->queue($request->user(), $request->input('kind'), $request->integer('page', 1)));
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
