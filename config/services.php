<?php

// OAuth returns to the signed-in portal, even when APP_URL is the public board.
$portal = env('PORTAL_DOMAIN') ? 'https://app.'.env('PORTAL_DOMAIN') : rtrim(env('APP_URL', 'http://localhost'), '/');
$social = static fn (string $provider) => [
    'enabled' => env(strtoupper($provider).'_LOGIN_ENABLED', false),
    'client_id' => env(strtoupper($provider).'_CLIENT_ID'),
    'client_secret' => env(strtoupper($provider).'_CLIENT_SECRET'),
    'redirect' => $portal.'/auth/'.$provider.'/callback',
    'guzzle' => ['connect_timeout' => 3, 'timeout' => 8, 'allow_redirects' => false],
];

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'push' => [
        'subject' => env('VAPID_SUBJECT'),
        'publicKey' => env('VAPID_PUBLIC_KEY'),
        'privateKey' => env('VAPID_PRIVATE_KEY'),
    ],

    'emailoctopus' => [
        'api_key' => env('EMAILOCTOPUS_API_KEY'),
        'list_id' => env('EMAILOCTOPUS_LIST_ID'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'google' => $social('google'),
    'linkedin-openid' => $social('linkedin'),
    'facebook' => $social('facebook'),

    'calendars' => [
        'google' => [
            'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
        ],
        'microsoft' => [
            'client_id' => env('MICROSOFT_CALENDAR_CLIENT_ID'),
            'client_secret' => env('MICROSOFT_CALENDAR_CLIENT_SECRET'),
        ],
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
