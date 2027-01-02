<?php

namespace App\Http\Controllers\Employer;

use App\Http\Requests\OwnerAnalyticsRequest;
use App\Services\EngagementAnalytics;
use Illuminate\Http\Response;

final class EngagementAnalyticsController
{
    public function __invoke(OwnerAnalyticsRequest $request): Response
    {
        $data = $request->results(fn (...$scope) => (new EngagementAnalytics(...$scope))->report());

        return response()->view('employer.engagement', $data)
            ->header('Cache-Control', 'private, no-store');
    }
}
