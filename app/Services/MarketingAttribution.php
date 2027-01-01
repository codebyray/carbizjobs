<?php

namespace App\Services;

use App\Models\CampaignLink;
use App\Models\EarlyAccessInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MarketingAttribution
{
    public const SESSION = 'marketing_entry';

    private const SOURCES = [
        'social' => [
            'linkedin.com' => 'linkedin', 'lnkd.in' => 'linkedin', 'facebook.com' => 'facebook',
            'fb.com' => 'facebook', 'instagram.com' => 'instagram', 'threads.net' => 'threads',
            'x.com' => 'x', 'twitter.com' => 'x', 't.co' => 'x', 'youtube.com' => 'youtube',
            'reddit.com' => 'reddit', 'tiktok.com' => 'tiktok', 'pinterest.com' => 'pinterest',
        ],
        'organic' => [
            'google.com' => 'google', 'bing.com' => 'bing', 'duckduckgo.com' => 'duckduckgo',
            'search.yahoo.com' => 'yahoo',
        ],
    ];

    // Called only after successful guest HTML responses. Do not collect private pages.
    public static function landing(Request $request): void
    {
        if (! $request->routeIs(...array_keys(CampaignLink::DESTINATIONS))
            && ! $request->routeIs('jobs.locations', 'jobs.place', 'jobs.category', 'jobs.category.place', 'jobs.department.place', 'jobs.department', 'jobs.listing', 'jobs.partner', 'companies.show', 'register', 'help.index', 'help.article', 'info.*')) {
            return;
        }

        if ($request->query->has('utm_campaign')) {
            $link = self::matchLink($request);
            if ($link) {
                self::record($request, $link->source, $link->medium, $link->id);
            }

            return;
        }

        if ($channel = $request->attributes->get('job_share_channel')) {
            self::record($request, 'job-'.$channel, match ($channel) {
                'linkedin', 'facebook', 'social' => 'social',
                'email' => 'email',
                'flyer', 'qr', 'graphic' => 'qr',
                default => 'referral',
            });

            return;
        }

        if ($request->attributes->get('widget_landing')) {
            self::record($request, 'widget', 'referral');

            return;
        }

        $host = strtolower((string) parse_url((string) $request->header('referer'), PHP_URL_HOST));
        $own = config('app.portal_domain') ?: $request->getHost();
        if (! $host || $host === $own || str_ends_with($host, '.'.$own)) {
            // Opening the signup page or navigating internally never overwrites a source.
            if (! self::current()) {
                self::record($request, 'direct', 'none');
            }

            return;
        }

        foreach (self::SOURCES as $medium => $domains) {
            foreach ($domains as $domain => $source) {
                if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                    self::record($request, $source, $medium);

                    return;
                }
            }
        }

        self::record($request, 'other', 'referral');
    }

    private static function matchLink(Request $request): ?CampaignLink
    {
        $query = $request->query();
        $tags = [];
        foreach (['campaign' => 80] + CampaignLink::TAGS as $key => $limit) {
            $value = $query['utm_'.$key] ?? '';
            if ($value === '' && in_array($key, ['term', 'content'], true)) {
                $tags[$key] = '';

                continue;
            }
            if (! is_string($value) || strlen($value) > $limit || ! preg_match(CampaignLink::FORMAT, $value)) {
                return null;
            }
            $tags[$key] = $value;
        }

        $slug = $tags['campaign'];
        unset($tags['campaign']);

        return CampaignLink::whereHas('campaign', fn ($q) => $q->where('active', true)->where('slug', $slug))
            ->where('destination', $request->route()->getName())->where($tags)->first();
    }

    public static function memberReferral(Request $request): void
    {
        if (! $request->expectsJson()) {
            self::record($request, 'member', 'referral');
        }
    }

    private static function record(Request $request, string $source, string $medium, ?int $link = null): void
    {
        // Rotate the deduplication key daily and per channel. Never persist a session ID.
        $now = now('UTC');
        $day = $now->toDateString();
        $entry = $request->session()->get(self::SESSION);
        $nonce = ($entry['day'] ?? null) === $day ? $entry['nonce'] : bin2hex(random_bytes(16));
        $key = hash('sha256', implode('|', [$nonce, $link, $source, $medium]));
        if (($entry['key'] ?? null) === $key) {
            return;
        }

        $visits = DB::table('marketing_visits');
        $visits->insertOrIgnore([
            'visit_key' => $key, 'source' => $source, 'medium' => $medium,
            'campaign_link_id' => $link, 'created_at' => $now,
        ]);
        $id = $visits->where('visit_key', $key)->value('id');
        $request->session()->put(self::SESSION, compact('id', 'key', 'day', 'nonce') + ['until' => $now->addDays(30)->timestamp]);
    }

    public static function current(): ?int
    {
        $entry = session(self::SESSION);

        return ($entry['until'] ?? 0) > now()->timestamp ? $entry['id'] : null;
    }

    public static function registered(User $user, string $role, ?EarlyAccessInvitation $invitation): void
    {
        if (str_ends_with(strtolower($user->email), '@carbizjobs.invalid')) {
            return;
        }

        // One registration per visit, including an email-bound waitlist handoff.
        $waitlist = $invitation?->email ? $invitation->marketing_visit_id : null;
        foreach (array_unique(array_filter([$waitlist, self::current()])) as $id) {
            $claimed = DB::table('marketing_visits')->where('id', $id)->whereNull('registered_at')
                ->where('created_at', '>', now()->subDays(30))
                ->update(['user_id' => $user->id, 'role' => $role, 'registered_at' => $user->created_at]);
            if ($claimed) {
                return;
            }
        }
    }
}
