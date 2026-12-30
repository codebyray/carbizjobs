<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// A random key for this session and UTC day only. Never link visits to account IDs.
final class ConversionVisits
{
    public const ACTIONS = ['annual', 'compare', 'free', 'paid'];

    public static function pricing(Request $request): void
    {
        $visit = self::visit($request, true);
        $visit?->whereNull('pricing_at')->update(['pricing_at' => now(), 'guest_at' => $request->user() ? null : now()]);
    }

    public static function engage(Request $request, string $action): void
    {
        if (in_array($action, self::ACTIONS, true)) {
            self::visit($request)?->whereNotNull('pricing_at')->whereNull($action.'_at')->update([$action.'_at' => now()]);
        }
    }

    public static function registration(Request $request, bool $employer): void
    {
        $visit = self::visit($request, true);
        if ($visit) {
            (clone $visit)->whereNull('signup_opened_at')->update(['signup_opened_at' => now()]);
            if ($employer) {
                $visit->whereNull('registration_at')->update(['registration_at' => now()]);
            }
        }
    }

    public static function completed(Request $request, bool $employer): void
    {
        $visit = self::visit($request);
        if ($visit) {
            (clone $visit)->whereNotNull('signup_opened_at')->whereNull('signup_completed_at')->update(['signup_completed_at' => now()]);
            if ($employer) {
                $visit->whereNull('registered_at')->update(['registered_at' => now()]);
            }
        }
    }

    private static function visit(Request $request, bool $create = false): ?Builder
    {
        if (! $request->hasSession() || $request->isMethod('head') || $request->prefetch()
            || $request->user()?->can('admin.access') || str_ends_with((string) $request->user()?->email, '@carbizjobs.invalid')
            || preg_match('/bot\b|crawler|spider|preview|slurp/i', (string) $request->userAgent())) {
            return null;
        }

        $visit = $request->session()->get('conversion_visit');
        $day = now('UTC')->toDateString();
        if (($visit['day'] ?? null) !== $day) {
            if (! $create) {
                return null;
            }
            $visit = ['day' => $day, 'id' => (string) Str::uuid()];
            DB::table('conversion_visits')->insert(['id' => $visit['id'], 'created_at' => now()]);
            $request->session()->put('conversion_visit', $visit);
        }

        return DB::table('conversion_visits')->where('id', $visit['id']);
    }
}
