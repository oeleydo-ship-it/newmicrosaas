<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Server Side Rendering
    |--------------------------------------------------------------------------
    | Disabled by default in local/testing where no Node SSR daemon is running
    | on 127.0.0.1:13714 (avoids per-request connection timeout delays in dev).
    | Enable in production via INERTIA_SSR_ENABLED=true.
    */
    'ssr' => [
        'enabled' => (bool) env('INERTIA_SSR_ENABLED', env('APP_ENV', 'production') === 'production'),
        'url' => env('INERTIA_SSR_URL', 'http://127.0.0.1:13714'),
        'bundle' => base_path('bootstrap/ssr/ssr.js'),
    ],

    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => [
            resource_path('js/Pages'),
        ],
        'page_extensions' => [
            'js',
            'jsx',
            'svelte',
            'ts',
            'tsx',
            'vue',
        ],
    ],
];
