<?php

return [
    /*
     * Global cap on extraction jobs running at once (ExtractionConcurrency). A job that cannot get a slot must
     * release(30) itself back to the queue.
     */
    'max_concurrent_extractions' => (int) env('SUBMISSION_MAX_CONCURRENT_EXTRACTIONS', 5),

    // Cache store holding the slot keys. Must be shared by all workers (redis); tests use "array".
    'concurrency_store' => env('SUBMISSION_CONCURRENCY_STORE', 'redis'),

    // Redis connection and key prefix for the lease sorted set (only used when concurrency_store is "redis").
    'redis_connection' => env('SUBMISSION_REDIS_CONNECTION', 'default'),
    'redis_prefix' => env('SUBMISSION_REDIS_PREFIX', 'extraction'),

    // Seconds before an unreleased slot expires on its own (a crashed worker cannot hold it forever).
    // Keep above the job timeout (120s) plus the longest expected wait.
    'slot_ttl' => (int) env('SUBMISSION_SLOT_TTL', 300),

    // Per-user caps: simultaneously ACTIVE submissions (queued|processing|ready) and submissions in a rolling 24h.
    'max_active_per_user' => (int) env('SUBMISSION_MAX_ACTIVE_PER_USER', 3),
    'max_per_day' => (int) env('SUBMISSION_MAX_PER_DAY', 25),

    /*
     * Shared hosting suffixes. Every customer owns a subdomain, so `a.github.io` and `b.github.io` are unrelated
     * products. DuplicateDetector matches on the FULL host (never a registrable domain), which already keeps them
     * apart; this list additionally means a product pointing at the bare suffix (https://github.io) reserves nothing.
     *
     * Decision for ordinary domains: only a leading "www." is ignored. `app.example.com` and `example.com` are
     * DIFFERENT hosts and are not treated as the same product (a company's app/docs/blog subdomains are frequently
     * separate listings); an operator can link them explicitly with product_aliases.
     */
    'shared_hosting_suffixes' => [
        'github.io', 'gitlab.io', 'vercel.app', 'netlify.app', 'pages.dev', 'workers.dev', 'herokuapp.com', 'web.app',
        'firebaseapp.com', 'onrender.com', 'fly.dev', 'azurewebsites.net', 'cloudfront.net', 'amazonaws.com',
        'blogspot.com', 'wordpress.com', 'webflow.io', 'wixsite.com', 'notion.site', 'replit.app', 'repl.co', 'glitch.me',
        'streamlit.app', 'hf.space', 'railway.app', 'surge.sh', 'framer.website', 'carrd.co', 'bubbleapps.io', 'vercel.dev',
    ],

    /*
     * Hosts where the identity of a project is its URL path (github.com/acme/tool), not the host. Matched ONLY by
     * canonical URL equality, so two different repositories are never duplicates of each other.
     */
    'path_scoped_hosts' => [
        'github.com', 'gitlab.com', 'bitbucket.org', 'huggingface.co', 'chrome.google.com', 'chromewebstore.google.com',
        'play.google.com', 'apps.apple.com', 'producthunt.com', 'npmjs.com', 'pypi.org', 'medium.com', 'substack.com',
        'linkedin.com', 'x.com', 'twitter.com', 'facebook.com', 'instagram.com', 'youtube.com',
    ],

    /*
     * Route names for the duplicate-listing actions. They are offered ONLY when the route exists (Tasks 19/20 add
     * them); each is called with the product slug. Never render a dead button.
     */
    'duplicate_actions' => [
        'request_ownership' => 'products.ownership.create',
        'suggest_edit' => 'products.suggestions.create',
    ],

    /*
     * User uploads on the preview page (logo / screenshot). Checked three times: Laravel file size + finfo MIME, then
     * ImageOptimizer (magic bytes, SVG refusal, header-only dimension check, decode, re-encode to WebP).
     */
    'uploads' => [
        'logo_max_kb' => (int) env('SUBMISSION_UPLOAD_LOGO_MAX_KB', 10240),
        'screenshot_max_kb' => (int) env('SUBMISSION_UPLOAD_SCREENSHOT_MAX_KB', 20480),
        'mimes' => ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/svg+xml'],
    ],

    /*
     * Approved products serve their logo and screenshot from /media/products/{id}/{file} (docs/EXTRACTION.md): the
     * objects live under this prefix of the private screenshots disk and are streamed only while the product is
     * published. Submission assets of unapproved products are never reachable without authorization.
     */
    'public_media_prefix' => 'products',

    // Rejection reasons a moderator can pick; free text (max 500) can be added to any of them.
    'rejection_presets' => [
        'duplicate' => 'This product is already listed or is a duplicate.',
        'low_quality' => 'The listing is too low quality or incomplete.',
        'not_a_product' => 'This is not a product or service we list.',
        'spam' => 'This looks like spam or promotional abuse.',
        'unsafe' => 'The website appears unsafe or misleading.',
        'other' => 'Other (see the note).',
    ],
];
