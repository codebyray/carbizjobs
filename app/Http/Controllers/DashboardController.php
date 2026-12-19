<?php

namespace App\Http\Controllers;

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
            $user->can('admin.access') => __('Admin dashboard'),
            $user->can('employer.dashboard.view') => __('Employer dashboard'),
            $user->can('candidate.dashboard.view') => __('Candidate dashboard'),
            default => abort(403),
        };

        return view('dashboard', ['title' => $title, 'user' => $user]);
    }
}
