<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\ListingView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DistributionTraffic
{
    public const ENTRIES = [
        'direct' => 'Direct or unknown', 'site' => 'Car Business Jobs',
        'external' => 'Other websites', 'widget' => 'Embedded jobs',
    ];

    public static function career(Request $request, Employer $company): void
    {
        if (! ListingView::humanRequest($request) || $request->user()?->id === $company->user_id
            || $request->user()?->can('admin.access')) {
            return;
        }

        $day = now('UTC')->toDateString();
        $seen = $request->session()->get('career_visits', []);
        $key = $company->id.'.'.$company->user_id;
        if (($seen[$key] ?? null) === $day) {
            return;
        }

        $host = strtolower((string) parse_url((string) $request->header('referer'), PHP_URL_HOST));
        $channel = match (true) {
            $request->query('via') === 'widget' && $company->job_widget_id => 'widget',
            $host === '' => 'direct',
            $host === $request->getHost() || str_ends_with($host, '.'.$request->getHost()) => 'site',
            default => 'external',
        };
        self::increment($company, $channel);
        $seen[$key] = $day;
        $request->session()->put('career_visits', array_slice($seen, -100, null, true));
    }

    // The embed is sessionless. Count document loads, never users or referring sites.
    public static function widget(Request $request, Employer $company, bool $cards): void
    {
        if (ListingView::humanRequest($request)) {
            self::increment($company, $cards ? 'cards' : 'list');
        }
    }

    private static function increment(Employer $company, string $channel): void
    {
        $bucket = ['employer_id' => $company->id, 'owner_id' => $company->user_id,
            'active_on' => now('UTC')->toDateString(), 'channel' => $channel];
        DB::table('distribution_days')->upsert([$bucket + ['total' => 1]], array_keys($bucket), ['total' => DB::raw('total + 1')]);
    }
}
