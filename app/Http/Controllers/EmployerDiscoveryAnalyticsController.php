<?php

namespace App\Http\Controllers;

use App\Http\Requests\OwnerAnalyticsRequest;
use App\Services\EmployerDiscoveryAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class EmployerDiscoveryAnalyticsController
{
    public function platform(Request $request): Response
    {
        $input = $request->validate(['days' => 'sometimes|integer|in:7,30,90']);
        $days = (int) ($input['days'] ?? 30);
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($days - 1);
        $report = (new EmployerDiscoveryAnalytics($start, $end))->report();

        return response()->view('analytics.employer-discovery', compact('report', 'days', 'start', 'end') + ['admin' => true])
            ->header('Cache-Control', 'private, no-store');
    }

    public function employer(OwnerAnalyticsRequest $request): Response
    {
        $data = $request->results(EmployerDiscoveryAnalytics::employer(...));

        return response()->view('analytics.employer-discovery', $data + ['admin' => false])
            ->header('Cache-Control', 'private, no-store');
    }
}
