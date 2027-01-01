<?php

namespace App\Services;

use App\Models\JobCampaign;
use App\Models\JobListing;
use Illuminate\Http\Request;

final class JobCampaignAttribution
{
    public static function resolve(Request $request, JobListing $job): ?array
    {
        if ($job->is_confidential) {
            return null;
        }
        $key = 'job_campaign.'.$job->id;
        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $campaign = JobCampaign::available()->where('active', true)->where('job_listing_id', $job->id);
        if ($request->routeIs('jobs.listing')) {
            $code = $request->query('share');
            $channel = $request->query('channel');
            if (! is_string($code) || ! preg_match('/^[a-z0-9]{16}$/D', $code)
                || ! is_string($channel) || ! isset(JobCampaign::CHANNELS[$channel])) {
                return null;
            }
            $id = $campaign->where('code', $code)->value('id');
            $visit = ['id' => $id, 'channel' => $channel, 'at' => now()->timestamp];
        } else {
            $visit = $request->session()->get('campaign_visits.'.$job->id);
            if (! $visit || $visit['at'] < now()->subDays(7)->timestamp || ! $campaign->whereKey($visit['id'])->exists()) {
                return null;
            }
        }

        $request->attributes->set($key, $visit['id'] ? $visit : null);

        return $request->attributes->get($key);
    }

    public static function remember(Request $request, JobListing $job): void
    {
        $visit = self::resolve($request, $job);
        if (! $visit) {
            return;
        }
        $request->attributes->set('job_share_channel', $visit['channel']);
        $request->session()->forget('job_origins.'.$job->id);
        $visits = $request->session()->get('campaign_visits', []);
        unset($visits[$job->id]);
        $visits[$job->id] = $visit;
        $request->session()->put('campaign_visits', array_slice($visits, -30, null, true));
    }
}
