<?php

use App\Http\Middleware\CheckAccountVersion;
use App\Http\Middleware\RecordLaunchActivity;
use App\Http\Middleware\SearchVisibility;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SearchVisibility::class, CheckAccountVersion::class, RecordLaunchActivity::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['interest_body', 'question_body', 'appeal_reason', 'subscription', 'communication_body', 'next_steps', 'expected_response_on', 'candidate_answer', 'communication_preview']);
    })->create();
