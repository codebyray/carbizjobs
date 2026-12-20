<?php

namespace App\Http\Controllers;

use App\Services\ListingEvents;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class ListingImpressionController
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'source' => ['required', 'string', Rule::in(['search', 'company', 'directory', 'related', 'recommendations', 'saved'])],
            'ids' => ['required', 'array', 'list', 'max:30'],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ]);
        if (in_array($data['source'], ['recommendations', 'saved'], true)) {
            abort_unless($request->user()?->can('candidate-portal'), 403);
        }

        ListingEvents::impressions($request, $data['ids'], $data['source']);

        return response()->noContent();
    }
}
