<?php

namespace App\Enums;

use App\Models\PlatformSetting;

enum PromotionType: string
{
    case Highlighted = 'highlighted';
    case Featured = 'featured';
    case Bump = 'bump';

    public function label(): string
    {
        return match ($this) {
            self::Highlighted => 'Highlighted',
            self::Featured => 'Featured',
            self::Bump => 'One-time bump',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Highlighted => 'Stand out with a gold background in matching job results for '.$this->days().' days.',
            self::Featured => 'Appear in the Featured jobs section above matching results for '.$this->days().' days.',
            self::Bump => 'Move to the top of matching direct jobs once when sorted by newest. New postings can move ahead of you.',
        };
    }

    public function cents(): int
    {
        return PlatformSetting::option($this->value.'_cents');
    }

    public function price(): string
    {
        $cents = $this->cents();

        return '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
    }

    public function days(): int
    {
        return $this === self::Bump ? 0 : PlatformSetting::option($this->value.'_days');
    }
}
