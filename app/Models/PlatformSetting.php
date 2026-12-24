<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformSetting extends Model
{
    protected $casts = ['options' => 'array', 'revision' => 'integer'];

    public const SWITCHES = [
        'candidate_registration' => 'Allow candidate registrations',
        'employer_registration' => 'Allow employer registrations',
        'posting' => 'Allow new job postings and renewals',
        'review_jobs' => 'Review new submissions before publication',
        'review_renewals' => 'Review renewals before publication',
        'paid_upgrades' => 'Offer listing upgrades through checkout and plan credits',
        'candidate_directory' => 'Enable the candidate directory',
        'enforce_plans' => 'Enforce recruiting feature access, candidate contact limits and hiring team seats',
    ];

    public static function defaults(): array
    {
        return [
            'enforce_plans' => false,
            'listing_days' => JobListing::DURATION_DAYS,
            'highlighted_days' => 7, 'featured_days' => 7,
            'highlighted_cents' => config('promotions.prices.highlighted'),
            'featured_cents' => config('promotions.prices.featured'),
            'bump_cents' => config('promotions.prices.bump'),
            'contact_email' => null, 'contact_phone' => null,
        ] + array_fill_keys(array_keys(self::SWITCHES), true);
    }

    public static function option(string $key): mixed
    {
        $attributes = request()->attributes;
        if (! $attributes->has(self::class)) {
            $attributes->set(self::class, self::findOrFail(1)->options);
        }

        return $attributes->get(self::class)[$key] ?? self::defaults()[$key];
    }
}
