<?php

namespace App\Http\Controllers;

use App\Actions\ModerateProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ProfileCorrectionController
{
    public function __invoke(Request $request, int $report, ModerateProfile $moderate): RedirectResponse
    {
        $data = $request->validate([
            'version' => 'required|integer|min:1', 'revision' => 'required|integer|min:1',
            'message' => 'nullable|string|max:1000',
        ]);
        $case = $moderate->handle($request->user(), $report, 'submit', $data);

        return to_route($case->portfolio_project_id ? 'candidate.portfolio.index' : 'candidate.profile.edit')
            ->with('notice', 'Your changes were sent for review.');
    }
}
