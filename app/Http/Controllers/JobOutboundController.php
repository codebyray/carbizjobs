<?php

namespace App\Http\Controllers;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\ListingView;
use App\Models\ProviderMonth;
use App\Services\ListingEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class JobOutboundController
{
    public function __invoke(Request $request, string $kind, int $id): RedirectResponse
    {
        $job = ($kind === 'direct' ? JobListing::visible() : ExternalJob::visible())->findOrFail($id);
        abort_if($job instanceof JobListing && $job->acceptsOnSite(), 404);
        $url = $job->apply_url;
        abort_unless(filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            && parse_url($url, PHP_URL_HOST) !== 'carbizjobs.invalid', 404);

        $countable = ListingView::countable($request, $job);
        if ($job instanceof JobListing && ! $countable) {
            return redirect()->away($url);
        }
        $click = $job->clicks()->make([
            'visitor_id' => ListingEvents::visitor(),
        ]);
        $click->user()->associate($request->user());
        $click->save();
        if ($countable) {
            ListingEvents::record($job, 'click', ListingEvents::source($request));
        }
        if ($job instanceof ExternalJob && isset(config('job-feeds')[$job->source->slug])) {
            ProviderMonth::forProvider($job->source->slug)->increment('clicks');
        }

        return redirect()->away($url);
    }
}
