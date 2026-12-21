<?php

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

beforeEach(fn () => $this->actingAs(roleUser('user')));

afterEach(fn () => TrustProxies::flushState());

function analyzeFrom(string $forwardedFor)
{
    return test()->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
        ->postJson('/submit/analyze', ['url' => 'https://example.com'], ['X-Forwarded-For' => $forwardedFor]);
}

test('with no trusted proxies a spoofed X-Forwarded-For does not change the limiter bucket', function () {
    foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3'] as $ip) {
        analyzeFrom($ip)->assertOk();
    }
    analyzeFrom('4.4.4.4')->assertStatus(429);
});

test('with the proxy trusted each forwarded client gets its own bucket', function () {
    TrustProxies::at(['10.1.2.3']);
    TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR);

    foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3', '4.4.4.4'] as $ip) {
        analyzeFrom($ip)->assertOk();
    }
    // the same forwarded client still shares one bucket
    foreach (range(1, 3) as $_) {
        analyzeFrom('9.9.9.9');
    }
    analyzeFrom('9.9.9.9')->assertStatus(429);
});
