<?php

namespace App\Http\Controllers\Employer;

use App\Http\Requests\OwnerAnalyticsRequest;
use App\Services\ScreeningAnalytics;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

final class ScreeningAnalyticsController
{
    public function __invoke(OwnerAnalyticsRequest $request): Response
    {
        $data = $request->results(fn (...$scope) => (new ScreeningAnalytics(...$scope))->report());

        $rows = collect($data['report']['positions'] ?? [])->sortByDesc('applications');
        $page = min(max(1, $request->integer('page')), max(1, (int) ceil($rows->count() / 10)));
        $data['comparison'] = new LengthAwarePaginator($rows->forPage($page, 10), $rows->count(), 10, $page, [
            'path' => route('employer.analytics.screening'), 'fragment' => 'positions',
            'query' => ['days' => $data['days'], 'company' => $data['company']?->id],
        ]);

        return response()->view('employer.screening', $data)
            ->header('Cache-Control', 'private, no-store');
    }
}
