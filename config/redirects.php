<?php

return [
    // Only 404s whose path starts with one of these are looked up (anything else costs no cache/DB work).
    'prefixes' => ['/products/', '/categories/', '/forum/t/'],

    // Paths longer than this are never looked up.
    'max_path_length' => 255,

    // Cached lookups: hits and (short-lived) misses, in seconds.
    'hit_ttl' => 300,
    'miss_ttl' => 60,
];
