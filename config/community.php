<?php

return [
    /*
     * Vote abuse signals. We FLAG accounts (insert into abuse_flags for moderators to review); we never block.
     *
     * An account is flagged when it adds MORE THAN `threshold` product votes within `window_seconds`.
     * The signal is per account only: many accounts behind one shared IP (office, campus, CGNAT) never flag by themselves.
     * Keep the threshold below the `vote` rate limit (60/min per user) or the flag could never trigger.
     * An account already flagged for the same kind within `flag_cooldown_seconds` is not flagged again.
     */
    'vote_burst' => [
        'threshold' => (int) env('COMMUNITY_VOTE_BURST_THRESHOLD', 15),
        'window_seconds' => (int) env('COMMUNITY_VOTE_BURST_WINDOW', 60),
        'flag_cooldown_seconds' => (int) env('COMMUNITY_VOTE_BURST_COOLDOWN', 3600),
    ],

    /*
     * Reviews. Products are ranked by a Bayesian average: (prior_weight * C + n * avg) / (prior_weight + n), where C is
     * the mean rating of all visible reviews of published products (default_mean while there are none).
     */
    'reviews' => [
        'prior_weight' => (int) env('COMMUNITY_REVIEW_PRIOR_WEIGHT', 5),
        'default_mean' => (float) env('COMMUNITY_REVIEW_DEFAULT_MEAN', 3.0),
        'global_mean_ttl' => 300,
        'title_max' => 120,
        'body_min' => 20,
        'body_max' => 5000,
        'response_max' => 2000,
        'per_page' => 10,
    ],

    /*
     * Notification types. The in-app (database) notification is always created; label/description are shown on the
     * Settings page where the user chooses whether to ALSO receive an email (default: yes).
     */
    'notifications' => [
        'types' => [
            'product_approved' => ['label' => 'Listing approved', 'description' => 'A moderator approved a product you submitted.'],
            'product_rejected' => ['label' => 'Listing not accepted', 'description' => 'A moderator did not accept a product you submitted.'],
            'review_received' => ['label' => 'New review on your product', 'description' => 'Someone reviewed a product you own.'],
            'review_response' => ['label' => 'Owner response to your review', 'description' => 'The owner of a product responded to your review.'],
            'uptime_alert' => ['label' => 'Website down / back up', 'description' => 'Uptime monitoring detected your product website went down or recovered.'],
            'seo_alert' => ['label' => 'SEO score dropped', 'description' => 'A scheduled SEO audit found your product website\'s score dropped by 10 points or more.'],
            'blog_automation' => ['label' => 'Blog automation needs attention', 'description' => 'Generation keeps failing, the AI budget is used up, or the queue workers have stopped.', 'roles' => ['super_admin']],
        ],
        'per_page' => 15,
    ],

    /* Public profiles (/u/{username}). */
    'profile' => [
        'username_min' => 3,
        'username_max' => 30,
        'display_name_max' => 60,
        'bio_max' => 500,
        'reviews_per_page' => 10,
    ],
];
