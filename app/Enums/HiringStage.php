<?php

namespace App\Enums;

enum HiringStage: string
{
    case Shortlisted = 'shortlisted';
    case Contacted = 'contacted';
    case Interested = 'interested';
    case Interviewing = 'interviewing';
    case Offer = 'offer';
    case Hired = 'hired';
    case Rejected = 'rejected';

    public function label(): string
    {
        return $this === self::Offer ? 'Offer extended' : ucfirst($this->value);
    }
}
