<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Models\JobListing;
use App\Services\EmployerActions;
use App\Services\EmployerDashboard;
use App\Services\ListingInsights;
use App\Support\EmployerOnboarding;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $request->routeIs($user->dashboardRoute())) {
            return to_route($user->dashboardRoute());
        }

        $title = match (true) {
            $user->can('employer.dashboard.view') => __('Employer dashboard'),
            $user->can('candidate.dashboard.view') => __('Candidate dashboard'),
            default => abort(403),
        };

        if ($user->can('employer-portal')) {
            abort_unless($user->can('jobs.own.view'), 403);

            // Existing filtered dashboard links still open the complete listing manager.
            if ($request->hasAny(['q', 'status', 'page'])) {
                return $this->listings($request);
            }

            return $this->employer($request, $title);
        }

        if ($user->can('candidate-portal')) {
            return app(CandidateController::class)->dashboard($request);
        }

        return view('dashboard', ['title' => $title, 'user' => $user]);
    }

    public function guide(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(NoticeTopic::Onboarding->allowed($user), 403);
        $request->validate(['hidden' => ['required', 'boolean']]);

        $hidden = $request->boolean('hidden');
        $user->onboarding_dismissed_at = $hidden ? now() : null;
        $user->saveOrFail();

        return to_route('dashboard')->with('notice', $hidden
            ? 'Setup guide hidden. Getting started reminders stopped.'
            : 'Setup guide restored.');
    }

    private function employer(Request $request, string $title): View
    {
        $user = $request->user();
        $setup = EmployerOnboarding::dashboard($user);
        $restoreGuide = $setup && $user->onboarding_dismissed_at;
        if ($restoreGuide) {
            $setup = null;
        }

        $actionCenter = EmployerActions::allowed($user)
            ? app(EmployerActions::class)->queue($user, preview: true)
            : null;

        return view('employer.dashboard', compact('setup', 'restoreGuide', 'actionCenter', 'title')
            + $this->listingData($request, preview: true)
            + app(EmployerDashboard::class)->overview($user));
    }

    public function listings(Request $request): View
    {
        return view('employer.listings.index', $this->listingData($request, preview: false));
    }

    private function listingData(Request $request, bool $preview): array
    {
        $jobs = $request->user()->jobListings();
        $status = JobListing::STATUS_SQL;
        $liveCount = (clone $jobs)->visible()->count();
        $counts = (clone $jobs)->toBase()->selectRaw($status.' as stage, count(*) as total', [now()])
            ->groupBy('stage')->pluck('total', 'stage');
        $filter = ListingStatus::tryFrom($request->string('status')->toString());
        $live = $request->input('status') === 'live';
        $search = $request->string('q')->trim()->limit(100, '')->toString();
        $query = $jobs->when($live, fn ($q) => $q->visible())
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('job_listings.title', "%$search%")
                ->orWhereLike('job_listings.city', "%$search%")
                ->orWhereLike('employers.name', "%$search%")))
            ->when($filter, fn ($q) => $q->whereRaw($status.' = ?', [now(), $filter->value]))
            ->select('job_listings.*')->with(['employer', 'promotions' => fn ($q) => $q->active()->with('order')])->withCount(['views', 'clicks', 'saves', 'locationListings'])
            ->when($request->user()->can('applications.own.view'), fn ($q) => $q->withCount([
                'submissions' => fn ($entries) => $entries->receivedBy($request->user()),
            ]))
            ->orderByDesc('job_listings.updated_at')->orderByDesc('job_listings.id');
        $listings = $preview ? $query->limit(3)->get() : $query->paginate(10)->withQueryString();

        $insights = ListingInsights::forJobs($preview ? $listings->all() : $listings->items());

        return compact('insights', 'listings', 'counts', 'liveCount', 'filter', 'live', 'search');
    }
}
