<?php

namespace App\Http\Controllers;

use App\Services\SkillGapAnalysis;
use App\Support\CareerPaths;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class SkillGapController
{
    public function __invoke(Request $request, SkillGapAnalysis $analysis): View
    {
        $candidate = $request->user();
        $preferences = $candidate->recommendation_preferences ?? [];
        $guides = CareerPaths::guides();
        $roles = CareerPaths::roles($guides);

        $selected = $request->query('role');
        if ($selected === null) {
            $selected = array_values(array_intersect($preferences['categories'] ?? [], array_keys($roles)))[0] ?? null;
        }
        abort_if($selected !== null && (! is_string($selected) || ! isset($roles[$selected])), 404);
        $role = $roles[$selected] ?? null;
        $filtered = ! empty($preferences['location']) || ! empty($preferences['workplace']);
        $anywhere = $filtered && $request->query('scope') === 'all';

        return view('candidate.skill-gap', compact('guides', 'role', 'selected', 'filtered', 'anywhere')
            + ($role ? $analysis->analyze($candidate, $role, $anywhere) : []));
    }
}
