<?php

use App\Domain\Extraction\Screenshot\HttpScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotServiceResponse;
use Tests\Support\Images\FakeScreenshotTransport;
use Tests\Support\Images\ImageFixtures;
use Tests\Support\Ssrf\FakeDnsResolver;

function capturer(FakeScreenshotTransport $t, array $zones = ['acme.test' => ['93.184.216.34']], string $token = 'sekrit'): HttpScreenshotCapturer
{
    return new HttpScreenshotCapturer($t, new FakeDnsResolver($zones), token: $token, timeoutSeconds: 30);
}

it('returns both viewports from one service call and sends the shared secret', function () {
    $desktop = ImageFixtures::png(1440, 900);
    $mobile = ImageFixtures::png(390, 844);
    $t = FakeScreenshotTransport::ok(['desktop' => $desktop, 'mobile' => $mobile]);

    $r = capturer($t)->capture('https://acme.test/pricing?x=1');

    expect($t->calls)->toHaveCount(1);
    $call = $t->calls[0];
    expect($call['path'])->toBe('/capture')
        ->and($call['timeout'])->toBe(30)
        ->and($call['headers']['X-Screenshot-Token'])->toBe('sekrit')
        ->and($call['json']['url'])->toBe('https://acme.test/pricing?x=1')
        ->and($call['json']['viewport'])->toBe('both')
        ->and($call['json']['request_id'])->toBeString()->not->toBe('')
        ->and(array_keys($call['json']))->toEqualCanonicalizing(['url', 'viewport', 'request_id']);
    expect($r->images['desktop'])->toBe($desktop)->and($r->images['mobile'])->toBe($mobile)->and($r->error)->toBeNull();
});

it('records a partial result when one viewport fails', function () {
    $t = FakeScreenshotTransport::ok(['desktop' => ImageFixtures::png(1440, 900)], ['mobile' => 'navigation_timeout']);
    $r = capturer($t)->capture('https://acme.test/');

    expect(array_keys($r->images))->toBe(['desktop'])->and($r->error)->toBe('mobile:navigation_timeout');
});

it('turns a service outage into an empty result with an error code and never throws', function (FakeScreenshotTransport $t, string $code) {
    $r = capturer($t)->capture('https://acme.test/');

    expect($r->images)->toBe([])->and($r->isEmpty())->toBeTrue()->and($r->error)->toBe($code);
})->with([
    'connection refused' => [fn () => FakeScreenshotTransport::down('unavailable'), 'service_unavailable'],
    'timeout' => [fn () => FakeScreenshotTransport::down('timeout'), 'service_timeout'],
    'unauthorized' => [fn () => FakeScreenshotTransport::status(401, ['error' => 'unauthorized']), 'service_unauthorized'],
    'blocked by service' => [fn () => FakeScreenshotTransport::status(422, ['error' => 'blocked_url']), 'blocked_url'],
    'busy' => [fn () => FakeScreenshotTransport::status(429, ['error' => 'busy']), 'service_busy'],
    'navigation timeout' => [fn () => FakeScreenshotTransport::status(504, ['error' => 'navigation_timeout']), 'navigation_timeout'],
    'garbage 200' => [fn () => FakeScreenshotTransport::status(200, ['screenshots' => 'nope']), 'invalid_response'],
    'server error' => [fn () => FakeScreenshotTransport::status(500, []), 'service_error'],
]);

it('rejects screenshots that are not valid base64 images', function () {
    $t = new FakeScreenshotTransport(new ScreenshotServiceResponse(200, ['screenshots' => ['desktop' => ['mime' => 'image/png', 'data' => '!!!not base64!!!']], 'errors' => []]));
    $r = capturer($t)->capture('https://acme.test/');

    expect($r->images)->toBe([])->and($r->error)->toBe('invalid_response');
});

it('never calls the service for an unsafe url', function (string $url, array $zones) {
    $t = FakeScreenshotTransport::ok(['desktop' => ImageFixtures::png()]);
    $r = capturer($t, $zones)->capture($url);

    expect($t->calls)->toBe([])->and($r->error)->toBe('unsafe_url')->and($r->images)->toBe([]);
})->with([
    'ip literal' => ['http://169.254.169.254/latest', []],
    'loopback' => ['http://127.0.0.1/', []],
    'file' => ['file:///etc/passwd', []],
    'userinfo' => ['http://user@acme.test/', ['acme.test' => ['93.184.216.34']]],
    'resolves private' => ['https://evil.test/', ['evil.test' => ['10.0.0.5']]],
    'one private among public' => ['https://mixed.test/', ['mixed.test' => ['93.184.216.34', '192.168.1.1']]],
    'resolves nothing' => ['https://nxdomain.test/', []],
]);

it('is a no-op without a token configured', function () {
    $t = FakeScreenshotTransport::ok(['desktop' => ImageFixtures::png()]);
    $r = capturer($t, token: '')->capture('https://acme.test/');

    expect($t->calls)->toBe([])->and($r->error)->toBe('not_configured');
});
