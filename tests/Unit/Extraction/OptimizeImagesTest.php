<?php

use App\Domain\Extraction\Data\ExtractedField;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Screenshot\ScreenshotResult;
use App\Domain\Extraction\Services\ImageOptimizer;
use App\Domain\Extraction\Services\OptimizeImages;
use App\Support\Security\SafeFetcher;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Images\ImageFixtures;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

beforeEach(function () {
    Storage::fake('s3');
    config(['screenshots.disk' => 's3']);
});

function meta(?string $logo = null, ?string $og = null, ?string $favicon = null): ExtractedMetadata
{
    $f = fn (?string $v, string $src) => $v === null ? ExtractedField::missing() : new ExtractedField($v, $src, 0.8);
    $m = ExtractedMetadata::empty();

    return new ExtractedMetadata(
        $m->title, $m->name, $m->description, $m->canonical, $m->lang,
        $f($favicon, 'link:icon'), $f($logo, 'jsonld:logo'), $m->ogTitle, $m->ogDescription, $f($og, 'og:image'),
        $m->ogType, $m->twitterCard,
    );
}

function imgStep(string $bytes, string $type = 'image/png'): array
{
    return ['status' => 200, 'headers' => ['content-type' => $type], 'chunks' => [$bytes]];
}

/** @param list<array<string,mixed>> $script */
function assetsRunner(array $script, ?callable $clock = null, ?callable $onResolve = null, float $budget = 20.0): array
{
    $dns = new FakeDnsResolver(['acme.test' => ['93.184.216.34'], 'cdn.test' => ['93.184.216.35']], $onResolve);
    $transport = new FakeTransport($script);
    $fetcher = new SafeFetcher($dns, $transport, clock: $clock);

    return [new OptimizeImages(new ImageOptimizer, $fetcher, clock: $clock, budgetSeconds: $budget), $transport, $dns];
}

it('stores screenshots, a thumbnail and the chosen logo at deterministic private webp keys', function () {
    [$opt, $transport] = assetsRunner([imgStep(ImageFixtures::png(256, 256)), imgStep(ImageFixtures::jpeg(1200, 630), 'image/jpeg'), imgStep(ImageFixtures::gif(32, 32), 'image/gif')]);
    $shots = new ScreenshotResult(['desktop' => ImageFixtures::png(1440, 900), 'mobile' => ImageFixtures::png(390, 844)]);

    $assets = $opt->run(42, meta('https://acme.test/logo.png', 'https://acme.test/og.jpg', 'https://acme.test/fav.gif'), $shots)->toArray();

    $disk = Storage::disk('s3');
    foreach (['desktop', 'mobile', 'desktop_thumb'] as $k) {
        $p = $assets['screenshots'][$k]['path'];
        expect($p)->toMatch('#^submissions/42/screenshot-(desktop|mobile|desktop-thumb)-[0-9a-f]{16}\.webp$#')
            ->and($disk->exists($p))->toBeTrue()
            ->and($disk->getVisibility($p))->toBe('private')
            ->and($assets['screenshots'][$k]['bytes'])->toBe(strlen($disk->get($p)));
    }
    expect($assets['screenshots']['desktop']['width'])->toBe(1440)
        ->and($assets['screenshots']['desktop_thumb']['width'])->toBe(640)
        ->and($assets['screenshots']['mobile']['height'])->toBe(844);

    expect(array_keys($assets['images']))->toBe(['logo', 'og_image', 'favicon'])
        ->and($assets['images']['logo']['path'])->toMatch('#^submissions/42/logo-[0-9a-f]{16}\.webp$#')
        ->and($assets['images']['og_image']['path'])->toMatch('#^submissions/42/og-image-[0-9a-f]{16}\.webp$#')
        ->and($assets['images']['favicon']['path'])->toMatch('#^submissions/42/favicon-[0-9a-f]{16}\.webp$#')
        ->and($assets['images']['logo']['source_url'])->toBe('https://acme.test/logo.png');
    expect($assets['chosen_logo'])->toBe(['kind' => 'logo', 'reason' => 'logo_at_least_128px']);
});

it('derives the key from the output content hash so reruns write the same objects', function () {
    $mk = fn () => assetsRunner([imgStep(ImageFixtures::png(200, 200))])[0]
        ->run(7, meta('https://acme.test/l.png'), new ScreenshotResult(['desktop' => ImageFixtures::png(1440, 900)]))->toArray();

    $a = $mk();
    $b = $mk();

    expect($a['screenshots']['desktop']['path'])->toBe($b['screenshots']['desktop']['path'])
        ->and($a['images']['logo']['path'])->toBe($b['images']['logo']['path']);
    $name = basename($a['images']['logo']['path'], '.webp');
    $bytes = Storage::disk('s3')->get($a['images']['logo']['path']);
    expect($name)->toBe('logo-'.substr(hash('sha256', $bytes), 0, 16));
});

it('prefers a >=128px logo, then og image, then favicon, and records why', function (array $dims, string $expectKind, string $reason) {
    $script = [];
    foreach ($dims as [$w, $h]) {
        $script[] = imgStep(ImageFixtures::png($w, $h));
    }
    [$opt] = assetsRunner($script);
    $assets = $opt->run(1, meta('https://acme.test/l.png', 'https://acme.test/o.png', 'https://acme.test/f.png'), ScreenshotResult::none())->toArray();

    expect($assets['chosen_logo'])->toBe(['kind' => $expectKind, 'reason' => $reason]);
})->with([
    'big logo wins' => [[[128, 128], [1200, 630], [32, 32]], 'logo', 'logo_at_least_128px'],
    'small logo loses to og' => [[[64, 64], [1200, 630], [32, 32]], 'og_image', 'og_image_fallback'],
    'only favicon is usable' => [[[16, 16], [16, 16], [48, 48]], 'favicon', 'favicon_fallback'],
]);

it('skips svg candidates without fetching them and records why', function () {
    [$opt, $transport] = assetsRunner([imgStep(ImageFixtures::png(300, 300))]);
    $assets = $opt->run(1, meta('https://acme.test/logo.svg', 'https://acme.test/og.png'), ScreenshotResult::none())->toArray();

    expect($transport->requests)->toHaveCount(1)
        ->and($assets['skipped'])->toContain(['kind' => 'logo', 'url' => 'https://acme.test/logo.svg', 'reason' => 'svg_not_supported'])
        ->and($assets['images'])->toHaveKey('og_image')->not->toHaveKey('logo');
});

it('skips a candidate served as svg even from a png-looking url', function () {
    [$opt] = assetsRunner([imgStep(ImageFixtures::svg(), 'image/svg+xml')]);
    $assets = $opt->run(1, meta('https://acme.test/logo.png'), ScreenshotResult::none())->toArray();

    expect($assets['images'])->toBe([])->and($assets['skipped'][0]['reason'])->toBe('unsupported_content_type');
});

it('rejects a body that lies about its type (html served as image/png)', function () {
    [$opt] = assetsRunner([imgStep('<html>not an image</html>')]);
    $assets = $opt->run(1, meta('https://acme.test/logo.png'), ScreenshotResult::none())->toArray();

    expect($assets['images'])->toBe([])->and($assets['skipped'][0]['reason'])->toBe('unsupported_type');
});

it('rejects candidates over 2MB and decompression bombs', function () {
    [$opt, $t] = assetsRunner([
        ['status' => 200, 'headers' => ['content-type' => 'image/png', 'content-length' => (string) (3 * 1024 * 1024)], 'chunks' => ['x']],
        imgStep(ImageFixtures::pngClaiming(30000, 30000)),
    ]);
    $assets = $opt->run(1, meta('https://acme.test/big.png', 'https://acme.test/bomb.png'), ScreenshotResult::none())->toArray();

    expect($assets['images'])->toBe([])
        ->and(array_column($assets['skipped'], 'reason'))->toBe(['body_too_large', 'dimensions_too_large']);
});

it('only ever fetches through SafeFetcher: private hosts and ip literals never reach the transport', function () {
    [$opt, $transport, $dns] = assetsRunner([imgStep(ImageFixtures::png(300, 300))]);
    $assets = $opt->run(1, meta('http://169.254.169.254/latest/logo.png', 'https://10.0.0.1/o.png', 'https://internal.test/f.png'), ScreenshotResult::none())->toArray();

    expect($transport->requests)->toBe([])->and($assets['images'])->toBe([])
        ->and(count($assets['skipped']))->toBe(3);
});

it('fetches at most three distinct candidates', function () {
    [$opt, $transport] = assetsRunner([imgStep(ImageFixtures::png(300, 300))], null);
    $assets = $opt->run(1, meta('https://acme.test/same.png', 'https://acme.test/same.png', 'https://acme.test/same.png'), ScreenshotResult::none())->toArray();

    expect($transport->requests)->toHaveCount(1)->and(array_keys($assets['images']))->toBe(['logo']);
});

it('shares a 20s budget across candidate fetches and gives each fetch only the time that is left', function () {
    $now = 0.0;
    $clock = function () use (&$now) {
        return $now;
    };
    // every DNS lookup burns 8 fake seconds
    [$opt, $transport] = assetsRunner(
        [imgStep(ImageFixtures::png(200, 200)), imgStep(ImageFixtures::png(200, 200)), imgStep(ImageFixtures::png(200, 200))],
        $clock,
        function () use (&$now) {
            $now += 8;
        },
    );
    $assets = $opt->run(1, meta('https://acme.test/a.png', 'https://acme.test/b.png', 'https://acme.test/c.png'), ScreenshotResult::none())->toArray();

    // fetch 1: t=0..8 ok; fetch 2 starts at 8 with 12s left (cap 10): ok, t=16; fetch 3 starts at 16 with 4s left: DNS burns 8 -> timeout
    expect($transport->requests)->toHaveCount(2)
        ->and($transport->requests[0]->timeoutMs)->toBeLessThanOrEqual(10_000)
        ->and(array_keys($assets['images']))->toBe(['logo', 'og_image'])
        ->and(array_column($assets['skipped'], 'reason'))->toBe(['timeout']);
    // fetch 2 had 12s of budget left, the per-fetch cap is 10s
    expect($transport->requests[1]->timeoutMs)->toBeLessThanOrEqual(10_000);
});

it('stops fetching once the budget is gone', function () {
    $now = 0.0;
    $clock = function () use (&$now) {
        return $now;
    };
    [$opt, $transport, $dns] = assetsRunner([imgStep(ImageFixtures::png(200, 200))], $clock, function () use (&$now) {
        $now += 25;
    });
    $assets = $opt->run(1, meta('https://acme.test/a.png', 'https://acme.test/b.png', 'https://acme.test/c.png'), ScreenshotResult::none())->toArray();

    expect($dns->totalCalls())->toBe(1)
        ->and(array_column($assets['skipped'], 'reason'))->toBe(['timeout', 'budget_exhausted', 'budget_exhausted']);
});

it('records a screenshot that is not a valid image and keeps going', function () {
    [$opt] = assetsRunner([]);
    $assets = $opt->run(1, meta(), new ScreenshotResult(['desktop' => 'not an image', 'mobile' => ImageFixtures::png(390, 844)]))->toArray();

    expect($assets['screenshots'])->toHaveKey('mobile')->not->toHaveKey('desktop')
        ->and($assets['skipped'])->toContain(['kind' => 'screenshot_desktop', 'url' => null, 'reason' => 'unsupported_type']);
});

it('survives a storage failure without throwing', function () {
    Storage::shouldReceive('disk')->with('s3')->andReturn(new class
    {
        public function put(...$a): bool
        {
            return false;
        }
    });
    [$opt] = assetsRunner([]);
    $assets = $opt->run(1, meta(), new ScreenshotResult(['desktop' => ImageFixtures::png(1440, 900)]))->toArray();

    expect($assets['screenshots'])->toBe([])->and(array_column($assets['skipped'], 'reason'))->toContain('storage_failed');
});
