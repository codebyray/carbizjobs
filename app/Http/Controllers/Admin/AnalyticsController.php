<?php

namespace App\Http\Controllers\Admin;

use App\Services\PlatformAnalytics;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class AnalyticsController
{
    public function __invoke(Request $request): View
    {
        $data = $request->validate(['days' => 'sometimes|integer|in:7,30,90']);

        return view('admin.analytics', (new PlatformAnalytics((int) ($data['days'] ?? 30)))->report());
    }
}
