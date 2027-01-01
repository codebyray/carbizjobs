<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class SubscriptionPlan extends Model
{
    public const LIMITS = [
        'monthly_contacts' => 'Candidate contacts per month',
        'team_seats' => 'Hiring team seats',
        'featured_credits' => 'Featured credits',
        'highlighted_credits' => 'Highlighted credits',
        'bump_credits' => 'Bump credits',
    ];

    public const FEATURES = [
        'advanced_search' => 'Advanced candidate search',
        'advanced_analytics' => 'Advanced analytics',
        'bulk_actions' => 'Bulk candidate management',
        'career_media' => 'Career page gallery and video',
    ];

    protected function casts(): array
    {
        return [
            'is_free' => 'boolean', 'available' => 'boolean', 'revision' => 'integer',
            'monthly_cents' => 'integer', 'annual_cents' => 'integer',
        ] + array_fill_keys(array_keys(self::LIMITS), 'integer')
            + array_fill_keys(array_keys(self::FEATURES), 'boolean');
    }

    #[Scope]
    protected function catalog(Builder $query): void
    {
        $query->where('available', true)->orderBy('monthly_cents')->orderBy('id');
    }

    public static function free(): self
    {
        return self::where('is_free', true)->sole();
    }

    public function price(bool $annual = false): string
    {
        return self::usd($annual ? $this->annual_cents : $this->monthly_cents);
    }

    public function annualSavings(): ?string
    {
        $difference = 12 * $this->monthly_cents - $this->annual_cents;

        return $difference > 0 ? self::usd($difference) : null;
    }

    public static function usd(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
    }
}
