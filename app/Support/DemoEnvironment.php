<?php

namespace App\Support;

final class DemoEnvironment
{
    public static function label(): ?string
    {
        return match (app()->environment()) {
            'local' => 'Local',
            'dev' => 'Dev',
            'staging' => 'Staging',
            default => null,
        };
    }

    public static function enabled(): bool
    {
        return self::label() !== null;
    }
}
