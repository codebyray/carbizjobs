<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SearchVisibility
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->routeIs('home', 'info.about', 'info.contact', 'info.accessibility', 'help.*', 'employers', 'jobs.index', 'jobs.department', 'jobs.listing', 'jobs.partner', 'jobs.show', 'jobs.place', 'jobs.category', 'companies.show', 'companies.index', 'sitemap', 'sitemap.jobs', 'robots')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        } elseif ($request->routeIs('jobs.partner') || ($request->routeIs('help.index') && $request->hasAny(['q', 'audience']))) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        if ($request->routeIs('support.*', 'guest.support.*', 'admin.support.*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }

        return $response;
    }
}
