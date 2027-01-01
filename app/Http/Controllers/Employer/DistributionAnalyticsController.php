<?php

namespace App\Http\Controllers\Employer;

use App\Http\Requests\OwnerAnalyticsRequest;
use App\Services\DistributionAnalytics;
use Illuminate\Http\Response;

final class DistributionAnalyticsController
{
    public function __invoke(OwnerAnalyticsRequest $request): Response
    {
        $data = $request->results(fn (...$scope) => (new DistributionAnalytics(...$scope))->report());

        return response()->view('employer.distribution', $data)
            ->header('Cache-Control', 'private, no-store');
    }
}
