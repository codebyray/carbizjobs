<?php

namespace App\Enums;

enum ApplicationTemplate: string
{
    case Phone = 'phone';
    case Video = 'video';
    case InPerson = 'in_person';
    case Rejection = 'rejection';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Phone interview',
            self::Video => 'Video interview',
            self::InPerson => 'In-person interview',
            self::Rejection => 'Not selected',
        };
    }

    public function message(): string
    {
        if ($this === self::Rejection) {
            return 'Thank you for your time and interest in this role. We’ve decided to move forward with other candidates. We wish you the best in your job search.';
        }

        $format = match ($this) {
            self::Phone => 'a phone interview',
            self::Video => 'a video interview',
            self::InPerson => 'an in-person interview',
        };

        return "Thank you for applying. We’d like to invite you to {$format}. Please let us know if you’re interested. We’ll send time options through Car Business Jobs.";
    }
}
