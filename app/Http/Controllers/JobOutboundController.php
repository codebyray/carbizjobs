<?php

namespace App\Http\Controllers;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\ListingView;
use App\Models\ProviderMonth;
use App\Rules\PublicWebLink;
use App\Services\ListingEvents;
use App\Services\RecruitmentSafety;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

class JobOutboundController
{
    public function __invoke(Request $request, string $kind, int $id): RedirectResponse|Response
    {
        $job = ($kind === 'direct' ? JobListing::visible() : ExternalJob::visible())->findOrFail($id);
        abort_if($job->isSample() || ($job instanceof JobListing && $job->acceptsOnSite()), 404);
        $url = $job->apply_url;
        abort_if(Validator::make(['url' => $url], ['url' => ['required', new PublicWebLink]])->fails(), 404);
        $warnings = RecruitmentSafety::application($job);
        $destination = hash('sha256', $url);
        if ($request->isMethod('post')) {
            // The signed URL identifies the exact destination the visitor reviewed.
            abort_unless($request->query('destination') === $destination, 409, 'The application link changed. Reopen the job.');
        } elseif ($warnings) {
            $via = ListingEvents::source($request, $job);
            $continue = URL::temporarySignedRoute('jobs.continue', now()->addMinutes(10), [
                'kind' => $kind, 'id' => $id, 'destination' => $destination, 'via' => $via,
                'school' => $via === 'school' ? $request->query('school') : null,
            ]);

            return response()->view('application-warning', [
                'title' => $job->title, 'warnings' => $warnings, 'host' => parse_url($url, PHP_URL_HOST), 'continue' => $continue,
                'back' => $job->publicUrl(), 'report' => route('jobs.report', [$kind, $job->id]),
            ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        }
        $redirect = redirect()->away($url, $request->isMethod('post') ? 303 : 302, ['Referrer-Policy' => 'no-referrer']);

        $countable = ListingView::countable($request, $job);
        if ($job instanceof JobListing && ! $countable) {
            return $redirect;
        }
        $click = $job->clicks()->make([
            'visitor_id' => ListingEvents::visitor(),
        ]);
        $click->user()->associate($request->user());
        $click->save();
        if ($countable) {
            ListingEvents::record($job, 'click', ListingEvents::source($request, $job));
        }
        if ($job instanceof ExternalJob && isset(config('job-feeds')[$job->source->slug])) {
            ProviderMonth::forProvider($job->source->slug)->increment('clicks');
        }

        return $redirect;
    }
}
