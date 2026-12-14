<?php

return [
    'alternatives' => [
        'min_overlap' => (int) env('ALTERNATIVES_MIN_OVERLAP', 1),
        'limit' => 12,
    ],

    'compare' => [
        'min' => 2,
        'max' => 4,
    ],

    'collections' => [
        'per_page' => 18,
        'max_products' => 100,
    ],
];
