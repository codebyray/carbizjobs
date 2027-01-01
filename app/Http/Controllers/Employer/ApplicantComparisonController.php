<?php

namespace App\Http\Controllers\Employer;

use App\Services\ApplicantComparison;
use App\Services\ApplicantSelection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ApplicantComparisonController
{
    public function show(Request $request, ApplicantSelection $selection, ApplicantComparison $comparison): Response
    {
        $items = $selection->current($request);
        $listing = $items->first()['listing'] ?? null;
        $sections = $items->count() >= 2 ? $comparison->sections($request->user(), $items) : [];

        return response()->view('employer.comparison.show', compact('items', 'listing', 'sections'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, ApplicantSelection $selection): JsonResponse|RedirectResponse
    {
        $source = ['sometimes', 'string', 'regex:/^(application|pipeline)-[1-9][0-9]{0,17}$/D'];
        $data = $request->validate([
            'add' => [...$source, 'prohibits:clear,remove'],
            'remove' => [...$source, 'prohibits:clear,add'],
            'clear' => 'sometimes|accepted|prohibits:add,remove',
        ]);
        abort_if(empty($data), 422, 'Choose an applicant to compare.');
        $items = $selection->current($request, $data['add'] ?? null, $data['remove'] ?? null, isset($data['clear']));

        if ($request->expectsJson()) {
            return response()->json(['html' => view('employer.comparison.tray', compact('items'))->render()])
                ->header('Cache-Control', 'private, no-store');
        }

        return back();
    }
}
