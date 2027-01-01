<?php

namespace App\Enums;

use App\Models\PlatformSetting;

enum SocialProvider: string
{
    case Google = 'google';
    case LinkedIn = 'linkedin';
    case Facebook = 'facebook';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::LinkedIn => 'LinkedIn',
            self::Facebook => 'Facebook',
        };
    }

    public function driver(): string
    {
        return $this === self::LinkedIn ? 'linkedin-openid' : $this->value;
    }

    public const MODES = [
        'enabled' => 'Enabled',
        'login' => 'Sign-in only',
        'paused' => 'Paused',
    ];

    public function setting(): string
    {
        return 'social_'.$this->value;
    }

    public function environmentIssue(): ?string
    {
        $config = config('services.'.$this->driver());

        return match (true) {
            ($config['enabled'] ?? false) !== true => 'Off in environment',
            blank($config['client_id'] ?? null), blank($config['client_secret'] ?? null) => 'Missing credentials',
            default => null,
        };
    }

    public function available(string $intent = 'login'): bool
    {
        if ($this->environmentIssue()) {
            return false;
        }

        return match (PlatformSetting::option($this->setting())) {
            'enabled' => true,
            'login' => $intent === 'login',
            default => false,
        };
    }
}
