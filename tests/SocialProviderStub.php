<?php

namespace Tests;

use App\Enums\SocialProvider;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

final class SocialProviderStub
{
    public static function configure(): MockHandler
    {
        $http = new MockHandler;
        foreach (SocialProvider::cases() as $provider) {
            $key = 'services.'.$provider->driver();
            config([
                $key.'.enabled' => true,
                $key.'.client_id' => 'test-'.$provider->value,
                $key.'.client_secret' => 'client-secret',
                $key.'.guzzle.handler' => HandlerStack::create($http),
            ]);
        }

        return $http;
    }

    public static function profile(MockHandler $http, string $subject = 'Subject-AA', ?string $email = 'alex@example.org'): void
    {
        $http->append(
            new Response(200, [], json_encode(['access_token' => 'access-test-only', 'refresh_token' => 'refresh-test-only', 'expires_in' => 3600])),
            new Response(200, [], json_encode([
                'id' => $subject, 'sub' => $subject, 'email' => $email, 'name' => 'Alex Taylor',
                'given_name' => 'Alex', 'family_name' => 'Taylor', 'email_verified' => true,
            ])),
        );
    }
}
