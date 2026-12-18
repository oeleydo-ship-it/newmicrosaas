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

    /*
     * Plan features (App\Domain\Billing\Services\PlanFeatures). `free` applies to every product owner; a plan key
     * applies while the owner has an active subscription to it. Admins and super admins get every feature.
     *
     * - uptime_monitoring: the owner can monitor their product's website; checks run every `uptime_interval_minutes`.
     * - widget_types: embeddable social-proof widget styles (badge | card | reviews).
     * - widget_unbranded: hide the "Featured on ..." credit line in the widget.
     */
    'features' => [
        'free' => [
            'uptime_monitoring' => false,
            'uptime_interval_minutes' => null,
            'widget_types' => ['badge'],
            'widget_unbranded' => false,
        ],
        'owner_pro' => [
            'uptime_monitoring' => true,
            'uptime_interval_minutes' => 5,
            'widget_types' => ['badge', 'card', 'reviews'],
            'widget_unbranded' => true,
        ],
    ],

    /*
     * While monetization is switched off nobody can buy a plan, so gated features would be unreachable. With this on
     * (default) every owner gets the best plan's features until monetization is enabled.
     */
    'unlock_features_when_disabled' => (bool) env('MONETIZATION_UNLOCK_FEATURES_WHEN_DISABLED', true),
];
