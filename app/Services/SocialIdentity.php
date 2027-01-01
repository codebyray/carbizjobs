<?php

namespace App\Services;

use App\Enums\SocialProvider;
use App\Models\ConnectedAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\FacebookProvider;
use Symfony\Component\HttpFoundation\RedirectResponse;
use UnexpectedValueException;

final readonly class SocialIdentity
{
    private function __construct(
        public SocialProvider $provider,
        public string $subjectHash,
        public ?string $hint,
        public ?string $name,
        public ?string $email,
    ) {}

    private static function client(SocialProvider $provider, Request $request): AbstractProvider
    {
        // A Socialite driver caches the last provider user. Start each exchange with a fresh driver.
        Socialite::forgetDrivers();
        $client = Socialite::driver($provider->driver())->setRequest($request);
        if ($client instanceof FacebookProvider) {
            $client->fields(['id', 'name', 'email']);
        }
        if ($provider === SocialProvider::Google) {
            $client->enablePKCE();
        }

        return $client;
    }

    public static function redirect(SocialProvider $provider, Request $request): RedirectResponse
    {
        return self::client($provider, $request)->redirect();
    }

    public static function resolve(SocialProvider $provider, Request $request): self
    {
        try {
            // Socialite validates the session state before redeeming the code.
            $profile = self::client($provider, $request)->user();
            $subject = $profile->getId();
            if ((! is_string($subject) && ! is_int($subject)) || blank($subject) || strlen((string) $subject) > 512) {
                throw new UnexpectedValueException;
            }

            // Email is optional and may change. Only use it for display and signup suggestions.
            $email = $profile->getEmail();
            $name = is_string($profile->getName()) ? Str::limit(Str::squish($profile->getName()), 80) : null;
            if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $prefix = strlen(Str::beforeLast($email, '@')) > 1 ? $email[0] : '';
                $hint = $prefix.'***@'.Str::afterLast($email, '@');
            } else {
                $hint = $name;
                $email = null;
            }

            return new self($provider, hash('sha256', (string) $subject), $hint, $name, $email);
        } finally {
            Socialite::forgetDrivers();
        }
    }

    public function account(): ?ConnectedAccount
    {
        return ConnectedAccount::where('provider', $this->provider)->where('subject_hash', $this->subjectHash)->first();
    }
}
