<?php

namespace App\Http\Controllers;

use App\Services\InterviewReadiness;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class InterviewReadinessController
{
    public function __invoke(Request $request, InterviewReadiness $readiness): Response
    {
        $request->validate(['days' => ['sometimes', 'integer', Rule::in(InterviewReadiness::PERIODS)]]);

        return response()->view('interviews.readiness', $readiness->report($request->user(), $request->integer('days', 30)))
            ->header('Cache-Control', 'private, no-store');
    }
}
