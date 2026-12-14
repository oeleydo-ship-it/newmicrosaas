<?php

return [
    /*
     * Default timezone for launch calendar days, scheduled activation, and daily ranking snapshots.
     * Can be overridden at runtime via platform_settings key `launch_timezone`.
     */
    'timezone' => env('LAUNCH_TIMEZONE', 'America/Los_Angeles'),

    /*
     * Whether newly scheduled launches wait in `pending_approval` for a moderator, or go straight to `scheduled`.
     * Can be overridden at runtime via platform_settings key `launch_require_approval`.
     */
    'require_approval' => (bool) env('LAUNCH_REQUIRE_APPROVAL', false),

    'tagline_max' => 160,
    'description_max' => 5000,
    'per_page' => 20,
];
