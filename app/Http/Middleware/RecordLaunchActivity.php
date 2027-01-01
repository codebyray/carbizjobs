<?php

namespace App\Http\Middleware;

use App\Services\MarketingAttribution;
use App\Services\SourcingAttribution;
use App\Services\VerificationEngagement;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class RecordLaunchActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $response->isSuccessful()
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $request->expectsJson() && ! $request->prefetch() && ! $request->routeIs('admin.*', 'horizon.*')
            && ! preg_match('/bot\b|crawler|spider|preview|slurp|facebookexternalhit|whatsapp|meta-externalagent/i', (string) $request->userAgent())) {
            rescue(fn () => $request->user() ? $this->record($request) : MarketingAttribution::landing($request));
            if ($request->user() && $response instanceof \Illuminate\Http\Response) {
                rescue(fn () => VerificationEngagement::visit($request, $response));
                if ($request->routeIs('employer.search.recommendations', 'candidates.show')) {
                    rescue(fn () => SourcingAttribution::visit($request, $response));
                }
            }
        }

        return $response;
    }

    private function record(Request $request): void
    {
        $user = $request->user();
        $day = now('UTC')->toDateString();
        $key = $user->id.'@'.$day;
        if ($request->session()->get('launch_activity') === $key
            || str_ends_with(strtolower($user->email), '@carbizjobs.invalid')
            || $user->hasRole('admin') || ! $user->hasAnyRole('candidate', 'employer')) {
            return;
        }

        // The composite key also de-duplicates simultaneous visits and multiple devices.
        DB::table('launch_activity_days')->insertOrIgnore(['user_id' => $user->id, 'active_on' => $day]);
        $request->session()->put('launch_activity', $key);
    }
}
