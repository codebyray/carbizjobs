<?php

// Each slug must identify one approved publisher for the life of its feed.
return array_filter([
    'thejobsapi' => [
        'name' => 'The Jobs API',
        'alerts' => true,
        'driver' => 'thejobsapi',
        'scheduled' => env('THEJOBSAPI_SCHEDULED_SYNC', env('APP_ENV') !== 'local'),
        'token' => env('THEJOBSAPI_KEY'),
        'website' => 'https://thejobsapi.com',
    ],

    'usajobs' => [
        'name' => 'USAJOBS',
        'alerts' => true,
        'driver' => 'usajobs',
        'website' => 'https://www.usajobs.gov',
        'hosts' => ['www.usajobs.gov'],
    ],

    // Copy this entry with a distinct slug and settings for each additional partner.
    'partner' => env('PARTNER_FEED_URL') ? [
        'name' => env('PARTNER_FEED_NAME', 'Dealership careers'),
        'driver' => env('PARTNER_FEED_DRIVER', 'json'),
        'url' => env('PARTNER_FEED_URL'),
        'alerts' => env('PARTNER_FEED_ALERTS', false),
        'affiliate' => env('PARTNER_FEED_AFFILIATE', false),
        'token' => env('PARTNER_FEED_TOKEN'),
        'hosts' => array_map('trim', explode(',', env('PARTNER_JOB_HOSTS', ''))),
    ] : null,
]);
