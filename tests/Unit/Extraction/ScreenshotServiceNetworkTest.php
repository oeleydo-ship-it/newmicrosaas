<?php

use App\Domain\Extraction\Screenshot\HttpScreenshotCapturer;
use App\Domain\Extraction\Services\ImageOptimizer;
use App\Infrastructure\CurlScreenshotServiceTransport;
use App\Support\Security\SystemDnsResolver;

/**
 * Live smoke tests against the real screenshot service (docker compose up -d screenshot-service) and the internet.
 * Excluded by default (group "network"). Run:
 *   docker compose exec app php artisan test --group=network --filter=ScreenshotServiceNetwork
 */
/** .env.testing has no (or stale) screenshot settings, so read the dev .env that compose also passes to the service. */
function liveEnv(string $key, string $default = ''): string
{
    if (is_file(base_path('.env')) && preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', (string) file_get_contents(base_path('.env')), $m)) {
        $v = trim($m[1], " \t\r\"'");
        if ($v !== '') {
            return $v;
        }
    }

    return $default !== '' ? $default : (string) getenv($key);
}

function liveTransport(): CurlScreenshotServiceTransport
{
    return new CurlScreenshotServiceTransport(liveEnv('SCREENSHOT_SERVICE_URL', 'http://screenshot-service:3000'));
}

function liveToken(): string
{
    return liveEnv('SCREENSHOT_SERVICE_TOKEN');
}

it('captures https://example.com at both viewports through the real service', function () {
    $r = (new HttpScreenshotCapturer(liveTransport(), new SystemDnsResolver, token: liveToken(), timeoutSeconds: 30))->capture('https://example.com/');

    expect($r->error)->toBeNull()->and(array_keys($r->images))->toBe(['desktop', 'mobile']);
    $opt = new ImageOptimizer;
    $desktop = $opt->optimize($r->images['desktop'], 'screenshot');
    $mobile = $opt->optimize($r->images['mobile'], 'screenshot');
    expect([$desktop->width, $desktop->height])->toBe([1440, 900])->and([$mobile->width, $mobile->height])->toBe([390, 844]);
})->group('network');

it('refuses a wrong token and a private target at the service itself', function () {
    $t = liveTransport();
    $bad = $t->post('/capture', ['url' => 'https://example.com/', 'viewport' => 'desktop', 'request_id' => 'smoke_000001'], ['X-Screenshot-Token' => 'nope'], 10);
    expect($bad->status)->toBe(401);

    foreach (['http://169.254.169.254/latest/meta-data/', 'http://localtest.me/'] as $url) { // localtest.me is a PUBLIC name that resolves to 127.0.0.1
        $r = $t->post('/capture', ['url' => $url, 'viewport' => 'desktop', 'request_id' => 'smoke_000002'], ['X-Screenshot-Token' => liveToken()], 20);
        expect($r->status)->toBe(422)->and($r->body['error'] ?? null)->toBe('blocked_url');
    }
})->group('network');
