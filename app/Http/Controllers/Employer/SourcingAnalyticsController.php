<?php

namespace App\Http\Controllers\Employer;

use App\Http\Requests\OwnerAnalyticsRequest;
use App\Services\SourcingAnalytics;
use Illuminate\Http\Response;

final class SourcingAnalyticsController
{
    public function __invoke(OwnerAnalyticsRequest $request): Response
    {
        $data = $request->results(fn (...$scope) => (new SourcingAnalytics(...$scope))->report());

        return response()->view('employer.sourcing', $data)
            ->header('Cache-Control', 'private, no-store');
    }
}
