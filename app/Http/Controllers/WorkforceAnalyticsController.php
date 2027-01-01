<?php

namespace App\Http\Controllers;

use App\Http\Requests\OwnerAnalyticsRequest;
use App\Services\WorkforceAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class WorkforceAnalyticsController
{
    public function platform(Request $request): Response
    {
        $input = $request->validate(['days' => 'sometimes|integer|in:7,30,90']);
        $days = (int) ($input['days'] ?? 30);
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($days - 1);
        $report = WorkforceAnalytics::platform($start, $end);

        return response()->view('analytics.workforce', compact('report', 'days', 'start', 'end') + ['admin' => true])
            ->header('Cache-Control', 'private, no-store');
    }

    public function employer(OwnerAnalyticsRequest $request): Response
    {
        $data = $request->results(WorkforceAnalytics::employer(...));

        return response()->view('analytics.workforce', $data + ['admin' => false])
            ->header('Cache-Control', 'private, no-store');
    }
}
