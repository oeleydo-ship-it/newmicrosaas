<?php

it('sends CSP, nosniff, X-Frame-Options, Referrer-Policy and Permissions-Policy headers on web responses', function () {
    $res = $this->get('/')->assertOk();

    expect($res->headers->get('Content-Security-Policy'))->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->and($res->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($res->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($res->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($res->headers->get('Permissions-Policy'))->toContain('camera=()');
});

it('adds HSTS on HTTPS requests', function () {
    $res = $this->get('https://localhost/')->assertOk();
    expect($res->headers->get('Strict-Transport-Security'))->toContain('max-age=31536000');
});
