<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

final class Newsletter
{
    public static function configured(): bool
    {
        return filled(config('services.emailoctopus.api_key')) && Str::isUuid(config('services.emailoctopus.list_id'));
    }

    public static function showSignup(): bool
    {
        return self::configured() || app()->environment('local', 'dev');
    }

    public static function subscribe(#[\SensitiveParameter] string $email): void
    {
        if (! self::configured()) {
            throw new RuntimeException('EmailOctopus is not configured.');
        }

        $list = config('services.emailoctopus.list_id');
        $email = Str::lower(trim($email));
        $key = 'newsletter:'.hash_hmac('sha256', $list.':'.$email, config('app.key'));

        RateLimiter::attempt($key, 1, function () use ($list, $email) {
            // Create only. Let the list control opt-in and preserve any previous unsubscribe.
            try {
                $response = Http::acceptJson()->withToken(config('services.emailoctopus.api_key'))
                    ->withoutRedirecting()->connectTimeout(2)->timeout(5)
                    ->post("https://api.emailoctopus.com/lists/{$list}/contacts", [
                        'email_address' => $email,
                    ]);
            } catch (ConnectionException) {
                throw new RuntimeException('EmailOctopus could not be reached.');
            }

            if (! $response->created() && ! $response->conflict()
                && $response->json('type') !== 'https://emailoctopus.com/api-documentation/v2#already-exists') {
                // Provider error bodies may contain the submitted address.
                throw new RuntimeException('EmailOctopus rejected the request (HTTP '.$response->status().').');
            }
        }, 600);
    }
}
