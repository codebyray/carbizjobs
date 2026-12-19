<?php

// Each slug must identify one approved publisher for the life of its feed.
return array_filter([
    'usajobs' => [
        'name' => 'USAJOBS',
        'driver' => 'usajobs',
        'website' => 'https://www.usajobs.gov',
        'hosts' => ['www.usajobs.gov'],
    ],

    // Copy this entry with a distinct slug and settings for each additional partner.
    'partner' => env('PARTNER_FEED_URL') ? [
        'name' => env('PARTNER_FEED_NAME', 'Dealership careers'),
        'driver' => 'json',
        'url' => env('PARTNER_FEED_URL'),
        'token' => env('PARTNER_FEED_TOKEN'),
        'hosts' => array_map('trim', explode(',', env('PARTNER_JOB_HOSTS', ''))),
    ] : null,
]);
