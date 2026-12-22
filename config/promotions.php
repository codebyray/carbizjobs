<?php

return [
    'prices' => [
        'highlighted' => (int) env('HIGHLIGHTED_PRICE_CENTS', 900),
        'featured' => (int) env('FEATURED_PRICE_CENTS', 1900),
        'bump' => (int) env('BUMP_PRICE_CENTS', 500),
    ],
    'stripe_secret' => env('STRIPE_SECRET'),
    'webhook_secret' => env('APP_ENV') === 'local' && env('STRIPE_CLI_WEBHOOK_SECRET')
        ? env('STRIPE_CLI_WEBHOOK_SECRET') : env('STRIPE_WEBHOOK_SECRET'),
    'subscriptions' => env('STRIPE_SUBSCRIPTIONS_ENABLED', env('APP_ENV') === 'local'),
    'allow_live' => env('STRIPE_ALLOW_LIVE', false),
];
