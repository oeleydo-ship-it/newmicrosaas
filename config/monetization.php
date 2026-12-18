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
    ],

    /*
     * Monthly subscription plans product owners buy from Dashboard -> Billing (Stripe Checkout, mode=subscription).
     * Keys must match `features` below. Prices are integer minor units. `owner_pro` keeps its historical key.
     */
    'subscription_plans' => [
        'starter' => [
            'name' => 'Starter',
            'tagline' => 'For a single product getting its first customers.',
            'amount_minor' => 900,
            'currency' => 'usd',
            'interval' => 'month',
        ],
        'owner_pro' => [
            'name' => 'Pro',
            'tagline' => 'Live social proof, fast uptime checks and daily SEO audits.',
            'amount_minor' => 2900,
            'currency' => 'usd',
            'interval' => 'month',
            'popular' => true,
        ],
        'business' => [
            'name' => 'Business',
            'tagline' => 'For teams running several products.',
            'amount_minor' => 7900,
            'currency' => 'usd',
            'interval' => 'month',
        ],
    ],

    /*
     * Plan features (App\Domain\Billing\Services\PlanFeatures). `free` applies to every product owner; a plan key
     * applies while the owner has an active subscription to it. Admins and super admins get every feature.
     *
     * - uptime_monitoring / uptime_interval_minutes / uptime_monitors_max: website monitoring of owned listings.
     * - seo_audits / seo_audit_interval_days / seo_manual_audits_per_day: saved + scheduled SEO audits of owned listings.
     * - widget_types / widget_unbranded: the embeddable badge/card/reviews widget, and hiding its credit line.
     * - social_proof_features: social-proof popup features (App\Domain\SocialProof\Features::ALL).
     * - social_proof_messages_max: custom announcement messages per widget.
     */
    'features' => [
        'free' => [
            'uptime_monitoring' => false,
            'uptime_interval_minutes' => null,
            'uptime_monitors_max' => 0,
            'seo_audits' => true,
            'seo_audit_interval_days' => null,
            'seo_manual_audits_per_day' => 1,
            'widget_types' => ['badge'],
            'widget_unbranded' => false,
            'social_proof_features' => ['upvotes', 'reviews', 'rating_summary', 'position', 'theme', 'timing'],
            'social_proof_messages_max' => 0,
        ],
        'starter' => [
            'uptime_monitoring' => true,
            'uptime_interval_minutes' => 15,
            'uptime_monitors_max' => 1,
            'seo_audits' => true,
            'seo_audit_interval_days' => 7,
            'seo_manual_audits_per_day' => 5,
            'widget_types' => ['badge', 'card'],
            'widget_unbranded' => false,
            'social_proof_features' => ['upvotes', 'reviews', 'rating_summary', 'position', 'theme', 'timing', 'bookmarks', 'activity_stats', 'live_visitors', 'custom_messages', 'mobile_and_dismiss', 'page_targeting', 'analytics'],
            'social_proof_messages_max' => 3,
        ],
        'owner_pro' => [
            'uptime_monitoring' => true,
            'uptime_interval_minutes' => 5,
            'uptime_monitors_max' => 5,
            'seo_audits' => true,
            'seo_audit_interval_days' => 1,
            'seo_manual_audits_per_day' => 20,
            'widget_types' => ['badge', 'card', 'reviews'],
            'widget_unbranded' => true,
            'social_proof_features' => ['*'],
            'social_proof_messages_max' => 10,
        ],
        'business' => [
            'uptime_monitoring' => true,
            'uptime_interval_minutes' => 1,
            'uptime_monitors_max' => 25,
            'seo_audits' => true,
            'seo_audit_interval_days' => 1,
            'seo_manual_audits_per_day' => 100,
            'widget_types' => ['badge', 'card', 'reviews'],
            'widget_unbranded' => true,
            'social_proof_features' => ['*'],
            'social_proof_messages_max' => 50,
        ],
    ],

    /*
     * While monetization is switched off nobody can buy a plan, so gated features would be unreachable. With this on
     * (default) every owner gets the best plan's features until monetization is enabled.
     */
    'unlock_features_when_disabled' => (bool) env('MONETIZATION_UNLOCK_FEATURES_WHEN_DISABLED', true),
];
