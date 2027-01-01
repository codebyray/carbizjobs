<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformSetting extends Model
{
    protected $casts = ['options' => 'array', 'revision' => 'integer'];

    public const SWITCHES = [
        'candidate_registration' => 'Allow candidate registrations',
        'employer_registration' => 'Allow employer registrations',
        'candidate_invite_only' => 'Require an invitation for candidate registration',
        'employer_invite_only' => 'Require an invitation for employer registration',
        'posting' => 'Allow new job postings and renewals',
        'review_jobs' => 'Review new submissions before publication',
        'review_renewals' => 'Review renewals before publication',
        'paid_upgrades' => 'Offer listing upgrades through checkout and plan credits',
        'candidate_directory' => 'Enable the candidate directory',
        'referrals' => 'Accept new candidate and employer referrals',
        'founding_applications' => 'Accept applications from approved company owners',
        'enforce_plans' => 'Enforce recruiting feature access, candidate contact limits and hiring team seats',
    ];

    public static function defaults(): array
    {
        return [
            'staff_social_google' => 'paused',
            'staff_social_linkedin' => 'paused',
            'staff_social_facebook' => 'paused',
            'social_google' => 'enabled',
            'social_linkedin' => 'enabled',
            'social_facebook' => 'enabled',
            'candidate_invite_only' => false,
            'employer_invite_only' => false,
            'enforce_plans' => false,
            'founding_limit' => 50,
            'referral_limit' => 5, 'referral_days' => 30, 'referral_type' => 'highlighted',
            'listing_days' => JobListing::DURATION_DAYS,
            'highlighted_days' => 7, 'featured_days' => 7,
            'highlighted_cents' => config('promotions.prices.highlighted'),
            'featured_cents' => config('promotions.prices.featured'),
            'bump_cents' => config('promotions.prices.bump'),
            'contact_email' => null, 'contact_phone' => null,
        ] + array_fill_keys(array_keys(self::SWITCHES), true);
    }

    public static function registrationModes(): array
    {
        return [
            'candidate' => self::registrationMode('candidate'),
            'employer' => self::registrationMode('employer'),
        ];
    }

    public static function registrationMode(string $role): string
    {
        if (! self::option($role.'_registration')) {
            return 'paused';
        }

        return self::option($role.'_invite_only') ? 'invite' : 'open';
    }

    // Hold through the transaction so a provider pause cannot race a signup or disconnect.
    public static function lockForConnections(): void
    {
        request()->attributes->set(self::class, self::sharedLock()->findOrFail(1)->options);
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
