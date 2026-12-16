<?php

return [
    /*
     * Feature flag: monetization is OFF by default.
     * Can also be toggled via platform_settings key `monetization_enabled`.
     */
    'enabled' => (bool) env('MONETIZATION_ENABLED', false),

    'currency' => strtolower((string) env('MONETIZATION_CURRENCY', 'usd')),

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'tolerance_seconds' => (int) env('STRIPE_WEBHOOK_TOLERANCE', 300),
    ],

    /* All prices stored as integer minor units (e.g. cents) + ISO 4217 currency code. */
    'plans' => [
        'sponsored_home' => [
            'name' => 'Homepage Sponsored Placement (7 days)',
            'slot' => 'home',
            'amount_minor' => 9900,
            'currency' => 'usd',
            'duration_days' => 7,
        ],
        'sponsored_directory' => [
            'name' => 'Directory Sponsored Placement (7 days)',
            'slot' => 'directory',
            'amount_minor' => 7900,
            'currency' => 'usd',
            'duration_days' => 7,
        ],
        'owner_pro' => [
            'name' => 'Owner Pro Subscription (Monthly)',
            'slot' => 'directory',
            'amount_minor' => 2900,
            'currency' => 'usd',
            'interval' => 'month',
        ],
    ],
];
