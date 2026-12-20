<?php

namespace App\Http\Controllers;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\ListingView;
use App\Models\ProviderMonth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class JobOutboundController
{
    public function __invoke(Request $request, string $kind, int $id): RedirectResponse
    {
        $job = ($kind === 'direct' ? JobListing::visible() : ExternalJob::visible())->findOrFail($id);
        $url = $job->apply_url;
        abort_unless(filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            && parse_url($url, PHP_URL_HOST) !== 'carbizjobs.invalid', 404);

        if ($job instanceof JobListing && ! ListingView::countable($request, $job)) {
            return redirect()->away($url);
        }
        $click = $job->clicks()->make([
            'visitor_id' => $request->session()->remember('job_visitor', fn () => (string) Str::uuid()),
        ]);
        $click->user()->associate($request->user());
        $click->save();
        if ($job instanceof ExternalJob && isset(config('job-feeds')[$job->source->slug])) {
            ProviderMonth::forProvider($job->source->slug)->increment('clicks');
        }

        return redirect()->away($url);
    }
}
