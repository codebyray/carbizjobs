<?php

namespace App\Http\Controllers;

use App\Services\EmployerDiscoveryTraffic;
use App\Services\ListingEvents;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class ListingImpressionController
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'source' => ['required', 'string', Rule::in(['search', 'company', ...array_keys(EmployerDiscoveryTraffic::SOURCES), 'related', 'recommendations', 'saved', 'comparison'])],
            'kind' => ['sometimes', Rule::in(['direct', 'partner'])],
            'ids' => ['required', 'array', 'list', 'max:30'],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ]);
        if (in_array($data['source'], ['recommendations', 'saved', 'employer_matches', 'employer_recent'], true)) {
            abort_unless($request->user()?->can('candidate-portal'), 403);
        }

        $partner = ($data['kind'] ?? 'direct') === 'partner';
        abort_if($partner && ! in_array($data['source'], ['search', 'recommendations', 'saved', 'comparison'], true), 422);
        ListingEvents::impressions($request, $data['ids'], $data['source'], $partner);

        return response()->noContent();
    }
}
