<?php

namespace App\Http\Controllers\Admin;

use App\Models\PlatformSetting;
use App\Services\AdminDigest;
use App\Services\ConversionAnalytics;
use App\Services\EmployerTrustAnalytics;
use App\Services\GrowthAnalytics;
use App\Services\LaunchAnalytics;
use App\Services\LaunchReadiness;
use App\Services\ListingHealthTrends;
use App\Services\PlatformAnalytics;
use App\Services\PlatformHealth;
use App\Services\PortfolioAnalytics;
use App\Services\RevenueAnalytics;
use App\Services\SearchIntelligence;
use App\Services\SocialAnalytics;
use App\Services\SubscriptionAnalytics;
use App\Services\TrustSafetyAnalytics;
use App\Services\VerificationAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AnalyticsController
{
    private const DAYS = 'sometimes|integer|in:7,30,90';

    public function __invoke(Request $request): View
    {
        return view('admin.analytics', (new PlatformAnalytics($this->days($request)))->report());
    }

    public function weekly(Request $request): View|RedirectResponse
    {
        $input = $request->validate(['week' => 'sometimes|date_format:Y-m-d']);
        $latest = AdminDigest::latestWeek();
        $week = isset($input['week']) ? CarbonImmutable::parse($input['week'], 'UTC') : $latest;
        if (! $week->isMonday() || $week > $latest) {
            throw ValidationException::withMessages(['week' => 'Select the Monday of a completed reporting week.']);
        }

        $earliest = CarbonImmutable::today('UTC')->subDays(179)->addWeek();
        if ($week < $earliest) {
            return to_route('admin.analytics.weekly')->with('notice', 'That comparison is outside the 180-day reporting history. Showing the latest week.');
        }

        return view('admin.weekly', (new AdminDigest($week))->report($request->user()) + [
            'days' => 7, 'week' => $week, 'latest' => $latest, 'earliest' => $earliest,
        ]);
    }

    public function search(Request $request): View
    {
        return view('admin.search', (new SearchIntelligence($this->days($request)))->report());
    }

    public function social(Request $request): View
    {
        return view('admin.social-analytics', SocialAnalytics::report($this->days($request)));
    }

    public function employerTrust(Request $request): View
    {
        return view('admin.employer-trust', (new EmployerTrustAnalytics($this->days($request)))->report());
    }

    public function trustSafety(Request $request): View
    {
        return view('admin.trust-safety', (new TrustSafetyAnalytics($this->days($request)))->report());
    }

    public function portfolios(Request $request): View
    {
        return view('admin.portfolios', PortfolioAnalytics::platform($this->days($request)));
    }

    public function verification(Request $request): View
    {
        return view('admin.verification', (new VerificationAnalytics($this->days($request)))->report());
    }

    public function growth(Request $request): View
    {
        $analytics = new GrowthAnalytics($this->days($request));

        return view('admin.growth', $analytics->report($request->user()->can('subscriptions.manage')));
    }

    public function launchAnalytics(Request $request): View
    {
        return view('admin.launch-analytics', (new LaunchAnalytics($this->days($request)))->report());
    }

    public function launch(LaunchReadiness $readiness): View
    {
        $report = $readiness->report();
        $controls = [];
        if (($report['checks']['settings']['status'] ?? null) === 'passed') {
            foreach (['candidate_registration' => 'Candidate registration', 'employer_registration' => 'Employer registration',
                'candidate_invite_only' => 'Candidate invitations required', 'employer_invite_only' => 'Employer invitations required',
                'posting' => 'Posting and renewals', 'review_jobs' => 'New listing review', 'review_renewals' => 'Renewal review',
                'founding_applications' => 'Founding applications',
                'candidate_directory' => 'Candidate directory'] as $key => $label) {
                $controls[$label] = PlatformSetting::option($key);
            }
        }

        return view('admin.launch', $report + ['controls' => $controls]);
    }

    public function health(Request $request, PlatformHealth $health): View
    {
        $days = $this->days($request);
        $admin = $request->user();
        $trends = $admin->can(['jobs.view', 'jobs.moderate', 'employers.view']) ? ListingHealthTrends::report($days) : [];

        return view('admin.health', $health->snapshot($admin) + $trends + ['days' => $days]);
    }

    public function conversions(Request $request): View
    {
        return view('admin.conversions', (new ConversionAnalytics($this->days($request)))->report());
    }

    public function subscriptions(Request $request): View
    {
        $input = $request->validate([
            'days' => self::DAYS,
            'queue' => 'sometimes|in:attention,ending,renewing,checkout',
            'page' => 'sometimes|integer|between:1,100000',
        ]);
        $queue = $input['queue'] ?? 'attention';
        $analytics = new SubscriptionAnalytics((int) ($input['days'] ?? 30));

        return view('admin.subscriptions', $analytics->report() + [
            'queue' => $queue,
            'companies' => $request->user()->can('employers.view') ? $analytics->companies($queue) : null,
        ]);
    }

    public function revenue(Request $request): View
    {
        $report = new RevenueAnalytics($this->days($request));

        return view('admin.revenue', $report->report($request->user()->can(['settings.manage', 'jobs.moderate'])));
    }

    private function days(Request $request): int
    {
        $data = $request->validate(['days' => self::DAYS]);

        return (int) ($data['days'] ?? 30);
    }
}
