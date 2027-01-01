<?php

namespace App\Services;

use App\Enums\SocialProvider;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SocialAnalytics
{
    public static function registered(SocialProvider $provider, bool $passwordless): void
    {
        self::record($provider, $passwordless ? ['registrations', 'passwordless'] : ['registrations']);
    }

    public static function linked(SocialProvider $provider): void
    {
        self::record($provider, ['links']);
    }

    public static function signedIn(SocialProvider $provider): void
    {
        self::record($provider, ['sign_ins']);
    }

    private static function record(SocialProvider $provider, array $counters): void
    {
        // Only committed actions count. Reporting failures must never interrupt authentication.
        DB::afterCommit(function () use ($provider, $counters) {
            $row = ['day' => now('UTC')->toDateString(), 'provider' => $provider->value];
            $updates = [];
            foreach ($counters as $counter) {
                $row[$counter] = 1;
                $updates[$counter] = DB::raw($counter.' + 1');
            }
            rescue(fn () => DB::table('social_provider_days')->upsert($row, ['day', 'provider'], $updates));
        });
    }

    // Count every account, including members still verifying email. Only a working
    // alternative counts as a backup when an administrator pauses a provider.
    public static function dependencies(): array
    {
        $enabled = array_filter(SocialProvider::cases(), fn ($provider) => $provider->available());

        return DB::table('connected_accounts as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.staff', false)->whereNull('u.password')->whereNotExists(function ($query) use ($enabled) {
                $query->selectRaw('1')->from('connected_accounts as backup')
                    ->where('backup.staff', false)->whereColumn('backup.user_id', 'c.user_id')->whereColumn('backup.id', '!=', 'c.id')
                    ->whereIn('backup.provider', array_column($enabled, 'value'));
            })->groupBy('c.provider')->selectRaw('c.provider, count(*) as total')->pluck('total', 'provider')->all();
    }

    public static function connections(): array
    {
        return DB::table('connected_accounts')->groupBy('provider')
            ->selectRaw('provider, count(*) as total')->pluck('total', 'provider')->all();
    }

    public static function report(int $days): array
    {
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($days - 1);
        $chart = new PlatformAnalytics($days, $start);
        $dates = $chart->dates();
        $rows = DB::table('social_provider_days')->whereBetween('day', [array_key_first($dates), array_key_last($dates)])->get();
        $daily = $rows->groupBy('day');
        $metrics = [
            'sign_ins' => ['Sign-ins', 'arrow-right-end-on-rectangle'],
            'registrations' => ['Registrations', 'user-plus'],
            'passwordless' => ['Passwordless signups', 'key'],
            'links' => ['New links', 'link'],
        ];
        foreach ($metrics as $key => $metric) {
            $metrics[$key][] = $daily->map(fn ($group) => $group->sum($key))->all();
        }
        $series = $chart->compare(array_keys($dates), $metrics);
        $dates = array_values($dates);
        $current = $rows->where('day', '>=', $start->toDateString());
        $providers = [];
        foreach (SocialProvider::cases() as $provider) {
            $activity = $current->where('provider', $provider->value);
            $providers[$provider->value] = ['label' => $provider->label()];
            foreach (array_keys($metrics) as $metric) {
                $providers[$provider->value][$metric] = $activity->sum($metric);
            }
        }

        $byMember = DB::table('connected_accounts')->selectRaw('user_id, count(*) as providers')->groupBy('user_id');
        $members = DB::table('users')->joinSub($byMember, 'links', 'links.user_id', '=', 'users.id')
            ->selectRaw('count(*) as linked, count(*) - count(password) as passwordless, count(case when providers > 1 then 1 end) as multiple')->first();
        $adoption = [];
        foreach (['candidate', 'employer'] as $role) {
            $adoption[$role] = User::activePortalMember($role)
                ->leftJoinSub($byMember, 'links', 'links.user_id', '=', 'users.id')
                ->selectRaw('count(*) as total, count(links.user_id) as linked')->toBase()->first();
        }
        $connections = self::connections();
        $tracking = CarbonImmutable::parse(DB::table('platform_signals')->where('name', 'social:tracking')->value('first_seen_at'), 'UTC');

        return compact('days', 'start', 'end', 'dates', 'series', 'providers', 'members', 'adoption', 'connections', 'tracking');
    }
}
