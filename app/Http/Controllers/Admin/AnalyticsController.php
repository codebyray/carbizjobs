<?php

namespace App\Http\Controllers\Admin;

use App\Services\PlatformAnalytics;
use App\Services\RevenueAnalytics;
use App\Services\SearchIntelligence;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class AnalyticsController
{
    public function __invoke(Request $request): View
    {
        return view('admin.analytics', (new PlatformAnalytics($this->days($request)))->report());
    }

    public function search(Request $request): View
    {
        return view('admin.search', (new SearchIntelligence($this->days($request)))->report());
    }

    public function revenue(Request $request): View
    {
        $report = new RevenueAnalytics($this->days($request));

        return view('admin.revenue', $report->report($request->user()->can(['settings.manage', 'jobs.moderate'])));
    }

    private function days(Request $request): int
    {
        $data = $request->validate(['days' => 'sometimes|integer|in:7,30,90']);

        return (int) ($data['days'] ?? 30);
    }
}
