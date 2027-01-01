<?php

namespace App\Services;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\ListingView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ListingEvents
{
    public const SOURCES = [
        'search' => 'Job search',
        'recommendations' => 'Recommendations',
        'company' => 'Company profiles',
        'directory' => 'Employer directory',
        'alerts' => 'Email alerts',
        'saved' => 'Saved jobs & tracker',
        'comparison' => 'Job comparison',
        'related' => 'Related jobs',
        'direct' => 'Direct or unknown',
        'legacy' => 'Earlier activity',
    ];

    public static function source(Request $request): string
    {
        $source = $request->input('via');
        if ($source === null && $request->routeIs('jobs.listing')) {
            // Only use the board path. Never store the referrer or search terms.
            $referrer = parse_url((string) $request->headers->get('referer'));
            if (($referrer['host'] ?? null) === $request->getHost() && (in_array($referrer['path'] ?? '/', ['/', '/jobs'], true)
                || Str::startsWith($referrer['path'] ?? '', ['/jobs/in/', '/jobs/department/', '/jobs/category/']))) {
                return 'search';
            }
        }

        return is_string($source) && $source !== 'legacy' && isset(self::SOURCES[$source]) ? $source : 'direct';
    }

    public static function visitor(): string
    {
        return session()->remember('job_visitor', fn () => (string) Str::uuid());
    }

    public static function record(JobListing|ExternalJob $job, string $event, string $source): void
    {
        DB::table($job instanceof ExternalJob ? 'external_job_events' : 'listing_events')->insertOrIgnore(self::row($job, $event, $source));
    }

    public static function impressions(Request $request, array $ids, string $source, bool $partner = false): void
    {
        $jobs = $partner
            ? ExternalJob::visible()->whereKey($ids)->get(['id'])
            : JobListing::visible()->whereKey($ids)->with('employer:id,user_id')
                ->get(['id', 'employer_id', 'is_confidential']);
        $rows = [];
        foreach ($jobs as $job) {
            if (! $partner && $job->is_confidential && in_array($source, ['company', 'directory'], true)) {
                continue;
            }
            if (ListingView::countable($request, $job)) {
                $rows[] = self::row($job, 'impression', $source);
            }
        }
        if ($rows) {
            DB::table($partner ? 'external_job_events' : 'listing_events')->insertOrIgnore($rows);
        }
    }

    private static function row(JobListing|ExternalJob $job, string $event, string $source): array
    {
        $at = now();

        return [
            ($job instanceof ExternalJob ? 'external_job_id' : 'job_listing_id') => $job->id,
            ...($job instanceof JobListing && in_array($event, ['apply_start', 'apply_submit'], true)
                ? ['has_screening' => $job->hasScreening()] : []),
            'event' => $event,
            'source' => $source,
            'visitor_id' => $event === 'save' ? null : self::visitor(),
            'created_at' => $at,
            'unique_day' => in_array($event, ['view', 'impression', 'apply_view', 'apply_start', 'apply_submit'], true) ? $at->toDateString() : null,
        ];
    }
}
