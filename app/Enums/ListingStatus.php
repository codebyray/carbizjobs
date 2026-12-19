<?php

namespace App\Enums;

enum ListingStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Pending => 'In review',
            self::Published => 'Published',
            self::Rejected => 'Needs changes',
            self::Expired => 'Expired',
            self::Archived => 'Closed',
        };
    }
}
