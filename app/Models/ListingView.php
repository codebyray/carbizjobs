<?php

namespace App\Models;

use App\Services\AlertAttribution;
use App\Services\EmployerDiscoveryTraffic;
use App\Services\JobCampaignAttribution;
use App\Services\ListingEvents;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

#[Fillable(['visitor_id'])]
class ListingView extends Model
{
    public const UPDATED_AT = null;

    public static function record(Request $request, JobListing|ExternalJob $job, ?string $source = null): void
    {
        if (! self::countable($request, $job)) {
            return;
        }
        if ($job instanceof JobListing) {
            $job->views()->firstOrCreate(['visitor_id' => ListingEvents::visitor()]);
        }
        $source ??= ListingEvents::source($request, $job);
        $school = $source === 'school' ? $request->attributes->get('verified_school.'.$job->id) : null;
        if ($source === 'campaign' && $job instanceof JobListing) {
            JobCampaignAttribution::remember($request, $job);
        }
        if ($job instanceof JobListing && ! $job->is_confidential && $source !== 'campaign') {
            EmployerDiscoveryTraffic::opening($request, $job, $source);
            if ($source === 'widget') {
                $request->attributes->set('widget_landing', true);
            }
            if ($job->acceptsOnSite() && ! in_array($source, ['direct', 'alerts', 'legacy'], true)) {
                $request->session()->forget('campaign_visits.'.$job->id);
                $visits = $request->session()->get('job_origins', []);
                unset($visits[$job->id]);
                $visits[$job->id] = ['source' => $source, 'school' => $school, 'published' => $job->published_at->timestamp, 'at' => now()->timestamp];
                $request->session()->put('job_origins', array_slice($visits, -30, null, true));
            }
        }
        if ($source === 'alerts') {
            AlertAttribution::click($request, $job);
        }
        ListingEvents::record($job, 'view', $source);
        // Capture the application method at view time, even if the job changes later.
        if ($job instanceof JobListing && $job->acceptsOnSite()) {
            ListingEvents::record($job, 'apply_view', $source);
        }
    }

    public static function countable(Request $request, JobListing|ExternalJob $job): bool
    {
        return self::humanRequest($request)
            && ($job instanceof ExternalJob || auth()->id() !== $job->employer->user_id) && ! auth()->user()?->can('admin.access');
    }

    public static function humanRequest(Request $request): bool
    {
        return ! $request->isMethod('head') && ! $request->prefetch()
            && ! preg_match('/bot\b|crawler|spider|preview|slurp|facebookexternalhit|whatsapp|meta-externalagent/i', (string) $request->userAgent());
    }

    public static function clickRate(JobListing $job): ?float
    {
        if (! $job->views_count) {
            return null;
        }
        $visitors = $job->views()->whereExists(fn ($q) => $q->selectRaw('1')->from('job_clicks')
            ->whereColumn('job_clicks.job_listing_id', 'listing_views.job_listing_id')
            ->whereColumn('job_clicks.visitor_id', 'listing_views.visitor_id')
            ->whereColumn('job_clicks.created_at', '>=', 'listing_views.created_at'))->count();

        return round(100 * $visitors / $job->views_count, 1);
    }
}
