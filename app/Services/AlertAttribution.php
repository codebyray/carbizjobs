<?php

namespace App\Services;

use App\Models\ExternalJob;
use App\Models\JobListing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AlertAttribution
{
    public static function click(Request $request, JobListing|ExternalJob $job): void
    {
        $id = $request->query('digest');
        if (! is_string($id) || ! Str::isUuid($id)) {
            return;
        }

        $direct = $job instanceof JobListing;
        $receipt = DB::table($direct ? 'job_alert_deliveries' : 'external_job_alert_deliveries')
            ->where('send_id', $id)->where('channel', 'mail')
            ->where($direct ? 'job_listing_id' : 'external_job_id', $job->id);
        if ($request->user()) {
            $receipt->where('user_id', $request->user()->id);
        }
        if ($direct) {
            $receipt->where('published_at', $job->published_at);
        }

        // A guest may log in to apply. Verify the actual recipient again on submission.
        if ($direct && $job->acceptsOnSite() && $receipt->exists()) {
            $request->session()->put('alert_clicks.'.$job->id, ['id' => $id, 'at' => now()->timestamp]);
        }
        $receipt->whereNull('clicked_at')->update(['clicked_at' => now()]);
    }

    public static function source(Request $request, JobListing $job, bool $submitted = false): string
    {
        $click = $request->session()->get('alert_clicks.'.$job->id);
        if (! $click || $click['at'] < now()->subDays(7)->timestamp) {
            return 'direct';
        }

        $receipt = DB::table('job_alert_deliveries')->where('user_id', $request->user()->id)
            ->where('job_listing_id', $job->id)->where('published_at', $job->published_at)
            ->where('channel', 'mail')->where('send_id', $click['id'])->whereNotNull('clicked_at');
        $matched = $submitted ? $receipt->whereNull('applied_at')->update(['applied_at' => now()]) : $receipt->exists();

        return $matched ? 'alerts' : 'direct';
    }
}
