<?php

namespace App\Services;

use App\Enums\SocialProvider;
use App\Models\EarlyAccessInvitation;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Features;

final class SocialRegistration
{
    public const EXPIRED = 'This registration expired or changed. Please start again.';

    public static function allowed(?string $grant): bool
    {
        if (! Features::enabled(Features::registration())) {
            return false;
        }

        if ($grant === null) {
            return in_array('open', PlatformSetting::registrationModes(), true);
        }

        $invite = EarlyAccessInvitation::grant($grant);

        return $invite && PlatformSetting::registrationMode($invite->role) !== 'paused';
    }

    public static function stage(SocialIdentity $identity, ?string $grant): void
    {
        // Only the registration form needs the unmasked name and email, never provider tokens.
        session()->put('social.signup', [
            'provider' => $identity->provider->value,
            'subject_hash' => $identity->subjectHash,
            'hint' => $identity->hint,
            'details' => Crypt::encryptString(json_encode([$identity->name, $identity->email], JSON_THROW_ON_ERROR)),
            'nonce' => Str::random(48),
            'grant' => $grant,
            'expires' => now()->addMinutes(15)->timestamp,
        ]);
    }

    private static function pending(): ?array
    {
        $pending = session('social.signup');
        if (! $pending || $pending['expires'] <= now()->timestamp
            || $pending['grant'] !== session(EarlyAccessInvitation::SESSION)
            || ! SocialProvider::from($pending['provider'])->available('register')) {
            session()->forget('social.signup');

            return null;
        }

        return $pending;
    }

    public static function form(): ?array
    {
        if (! $pending = self::pending()) {
            return null;
        }
        [$name, $email] = json_decode(Crypt::decryptString($pending['details']), true, flags: JSON_THROW_ON_ERROR);

        return [
            'name' => $name, 'email' => $email, 'nonce' => $pending['nonce'],
            'provider' => SocialProvider::from($pending['provider'])->label(), 'hint' => $pending['hint'],
        ];
    }

    // Called inside CreateNewUser. A conflict rolls back the user and invitation together.
    public static function attach(User $user, mixed $nonce): void
    {
        $pending = self::pending();
        if (! $pending || ! is_string($nonce) || ! hash_equals($pending['nonce'], $nonce)) {
            throw ValidationException::withMessages(['social' => self::EXPIRED]);
        }

        try {
            $account = $user->connectedAccounts()->forceCreate([
                'provider' => $pending['provider'], 'subject_hash' => $pending['subject_hash'], 'display_hint' => $pending['hint'],
            ]);
            SocialAnalytics::registered($account->provider, ! $user->hasPassword());
        } catch (UniqueConstraintViolationException) {
            session()->forget('social.signup');
            throw ValidationException::withMessages(['social' => 'This connection is unavailable. Please sign in instead.']);
        }
    }
}
