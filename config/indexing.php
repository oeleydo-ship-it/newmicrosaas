<?php

/*
| Telling search engines about new, changed and removed pages (docs/SEARCH_ENGINES.md).
| Switches and credentials live in Admin -> Search engines; this file holds the engineering limits.
*/
return [
    // Real calls to Bing and Google. On in production only, so a local copy or a test never announces its URLs.
    'external' => (bool) env('SEARCH_ENGINES_EXTERNAL', env('APP_ENV', 'production') === 'production'),

    'indexnow' => [
        'endpoint' => env('INDEXNOW_ENDPOINT', 'https://api.indexnow.org/indexnow'),
        'batch' => 1000, // the protocol allows 10,000 URLs per request
        'cooldown_minutes' => 10, // the same URL is not sent more often than this
    ],

    'google' => [
        'interval_minutes' => 60, // one sitemap submission covers everything published meanwhile
    ],

    // Minutes before each retry of a temporary failure. After the last one the submission counts as failed.
    'backoff_minutes' => [1, 5, 30, 120, 360],

    'manual_limit' => 10000,
    'keep_days' => 90,
];
