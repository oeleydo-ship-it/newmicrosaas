<?php

/*
| Site Scan (free tool, signed-in users): a background crawl of one website with a saved report.
| Every request goes through SafeFetcher; see docs/superpowers/specs/2026-12-21-site-scan-design.md.
*/
return [
    'max_pages' => (int) env('SITE_SCAN_MAX_PAGES', 25),

    // Pages opened in the isolated browser per scan (only those that look JavaScript-rendered; each takes seconds).
    'max_rendered_pages' => (int) env('SITE_SCAN_MAX_RENDERED_PAGES', 25),

    'per_user_per_day' => (int) env('SITE_SCAN_PER_DAY', 5),

    // One job works this long, then queues the next one. Stays far below the worker's 200 s limit.
    'job_budget_seconds' => 60,

    // Pause between pages so a scan never hammers a small site.
    'delay_ms' => (int) env('SITE_SCAN_DELAY_MS', 250),

    'keep_days' => (int) env('SITE_SCAN_KEEP_DAYS', 90),

    // A scan with no progress for this long counts as dead (worker restarted or crashed).
    'stale_minutes' => 10,
];
