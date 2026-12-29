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

        $information = $request->routeIs('info.*') && ! config('information.'.substr($request->route()->getName(), 5).'.draft', false);
        if (! $information && ! $request->routeIs('home', 'help.*', 'employers', 'pricing', 'jobs.index', 'jobs.department', 'jobs.listing', 'jobs.partner', 'jobs.show', 'jobs.place', 'jobs.category', 'candidates.show', 'companies.show', 'companies.index', 'sitemap', 'sitemap.jobs', 'robots')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        } elseif ($request->routeIs('jobs.partner') || ($request->routeIs('help.index') && $request->hasAny(['q', 'audience']))) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        if ($request->routeIs('horizon.*', 'candidates.*', 'candidate.profile.*', 'candidate.resumes.*', 'candidate.submissions.*', 'employer.applicants.*', 'employer.listings.show', 'candidate.contacts.*', 'messages.*', 'interviews.*', 'offers.*', 'admin.plans.*', 'admin.analytics.subscriptions', 'admin.analytics.conversions', 'employer.plan', 'employer.billing.*', 'admin.message-reports.*', 'employer.contacts.*', 'employer.pipeline.*', 'employer.teams.*', 'employer.analytics.recruiting', 'employer.shortlists.*', 'employer.search.*', 'support.*', 'guest.support.*', 'admin.support.*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }

        return $response;
    }
}
