<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Saved = 'saved';
    case Applied = 'applied';
    case Interviewing = 'interviewing';
    case Offer = 'offer';
    case Hired = 'hired';
    case Rejected = 'rejected';
    case Archived = 'archived';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function closed(): bool
    {
        return $this === self::Rejected || $this === self::Archived;
    }

    public function badge(): string
    {
        return match ($this) {
            self::Applied => 'draft',
            self::Interviewing => 'pending',
            self::Offer, self::Hired => 'active',
            self::Rejected => 'rejected',
            default => '',
        };
    }
}
