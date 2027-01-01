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

    public function setting(bool $staff = false): string
    {
        return ($staff ? 'staff_social_' : 'social_').$this->value;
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

    // A guest's role is unknown until the provider returns a linked identity.
    public function canStart(string $intent, bool $staff = false): bool
    {
        return $this->available($intent, $staff) || ($intent === 'login' && $this->available('login', true));
    }

    public function available(string $intent = 'login', bool $staff = false): bool
    {
        if ($this->environmentIssue() || ($staff && $intent === 'register')) {
            return false;
        }

        return match (PlatformSetting::option($this->setting($staff))) {
            'enabled' => true,
            'login' => $intent === 'login',
            default => false,
        };
    }
}
