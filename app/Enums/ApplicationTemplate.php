<?php

namespace App\Enums;

enum ApplicationTemplate: string
{
    case Consideration = 'consideration';
    case Question = 'question';
    case Phone = 'phone';
    case Video = 'video';
    case InPerson = 'in_person';
    case Rejection = 'rejection';

    public function label(): string
    {
        return match ($this) {
            self::Consideration => 'Still under consideration',
            self::Question => 'Request more information',
            self::Phone => 'Phone interview',
            self::Video => 'Video interview',
            self::InPerson => 'In-person interview',
            self::Rejection => 'Not selected',
        };
    }

    public function message(): string
    {
        if ($this === self::Consideration) {
            return 'Hi {name}, thank you for applying for {job}. Your application is still under consideration. We’ll follow up when we have an update.';
        }
        if ($this === self::Question) {
            return 'Hi {name}, could you tell us more about your experience related to {job}? Please reply here on your application.';
        }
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
