<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

#[Fillable(['visitor_id'])]
class ListingView extends Model
{
    public const UPDATED_AT = null;

    public static function record(Request $request, JobListing $job): void
    {
        if (! self::countable($request, $job) || $request->isMethod('head') || $request->prefetch()) {
            return;
        }
        $visitor = session()->remember('job_visitor', fn () => (string) Str::uuid());
        $job->views()->firstOrCreate(['visitor_id' => $visitor]);
    }

    public static function countable(Request $request, JobListing $job): bool
    {
        return auth()->id() !== $job->employer->user_id && ! auth()->user()?->can('admin.access')
            && ! preg_match('/bot\b|crawler|spider|preview|slurp/i', (string) $request->userAgent());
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
