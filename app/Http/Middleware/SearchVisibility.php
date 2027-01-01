<?php

namespace App\Http\Middleware;

use App\Support\PublicInformation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SearchVisibility
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $information = $request->routeIs('info.*') && ! PublicInformation::isDraft(substr($request->route()->getName(), 5));
        $public = $information || $request->routeIs('home', 'help.*', 'employers', 'pricing', 'jobs.index', 'jobs.department', 'jobs.listing', 'jobs.partner', 'jobs.show', 'salaries.*', 'careers.*', 'training.index', 'schools.*', 'for-candidates', 'apprenticeships.index', 'jobs.locations', 'jobs.department.place', 'jobs.place', 'jobs.category', 'jobs.category.place', 'jobs.category.legacy', 'candidates.show', 'companies.show', 'companies.index', 'sitemap', 'sitemap.jobs', 'robots');
        if (! $public || ! config('app.public_indexing')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        } elseif ($request->routeIs('jobs.partner') || ($request->routeIs('help.index') && $request->hasAny(['q', 'audience']))) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        // Private by default, including new portal routes, Livewire updates and signed links.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $sensitive = ! $public || $request->routeIs('candidates.*');
        if ($sensitive || $request->user()) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('Referrer-Policy', $sensitive ? 'no-referrer' : 'same-origin');
        }

        return $response;
    }
}
