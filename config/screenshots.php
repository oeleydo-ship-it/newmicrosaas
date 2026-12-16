<?php

/*
| Screenshot capture + asset storage (docs/SCREENSHOTS.md).
|
| driver: "http" calls the internal Playwright service, "null" captures nothing. Default: null under APP_ENV=testing,
| and also whenever SCREENSHOT_SERVICE_URL is unset; http otherwise.
| service_url is a FIXED, operator-set, compose-internal URL: never derived from user input.
*/
return [
    'driver' => env('SCREENSHOT_DRIVER') ?: (env('APP_ENV') === 'testing' ? 'null' : (env('SCREENSHOT_SERVICE_URL') ? 'http' : 'null')),
    'service_url' => env('SCREENSHOT_SERVICE_URL'),
    'token' => env('SCREENSHOT_SERVICE_TOKEN'),

    // Client-side wait for the service (it enforces its own 25s request budget).
    'timeout' => (int) env('SCREENSHOT_TIMEOUT', 30),

    // Private disk for processed images (never public-read): uses S3 when configured, otherwise private local storage.
    'disk' => env('SCREENSHOT_DISK') ?: ((env('AWS_ACCESS_KEY_ID') && env('AWS_BUCKET')) ? 's3' : 'local'),

    // Shared time budget for fetching logo/favicon/og-image candidates (each fetch also capped at 10s).
    'assets_budget_seconds' => (int) env('SCREENSHOT_ASSETS_BUDGET', 20),
    'max_candidates' => 3,
];
