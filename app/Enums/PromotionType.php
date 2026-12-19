<?php

namespace App\Enums;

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
            self::Highlighted => 'Stand out with a gold background in matching job results for 7 days.',
            self::Featured => 'Appear in the Featured jobs section above matching results for 7 days.',
            self::Bump => 'Move to the top of matching direct jobs once when sorted by newest. New postings can move ahead of you.',
        };
    }

    public function cents(): int
    {
        return config('promotions.prices.'.$this->value);
    }

    public function days(): int
    {
        return $this === self::Bump ? 0 : 7;
    }
}
