<?php

/*
| Security knobs that exist ONLY for the end-to-end test stack (docs/SECURITY-SSRF.md, "E2E allow-list").
|
| fetch_allow_hosts: exact lowercase hostnames SafeFetcher may fetch even though they resolve to a private address
| (the fixture site on the compose network). It is read from E2E_ALLOW_HOSTS and honoured ONLY when the application
| environment is "local" or "testing" (FetchAllowList). In any other environment the list is ignored, whatever the env
| var says. Never set E2E_ALLOW_HOSTS in a deployed environment.
*/
return [
    'fetch_allow_hosts' => array_values(array_filter(array_map(
        fn (string $h) => strtolower(trim($h)),
        explode(',', (string) env('E2E_ALLOW_HOSTS', '')),
    ))),
];
