<?php

use App\Domain\Extraction\Data\ExtractedField;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Screenshot\PublicFallbackScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotResult;
use App\Domain\Extraction\Services\ImageOptimizer;
use App\Domain\Extraction\Services\OptimizeImages;
use App\Support\Security\DnsResolver;
use App\Support\Security\FetchedPage;
use App\Support\Security\SafeFetcher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('captures a live desktop screenshot via public fallback when Playwright is not configured and blocks private IPs', function () {
    $fakeDns = new class implements DnsResolver
    {
        public function resolve(string $host, float $timeoutSeconds = 2.0): array
        {
            return $host === 'internal.local' ? ['127.0.0.1'] : ['93.184.216.34'];
        }
    };

    // Valid >4KB PNG bytes
    $im = imagecreatetruecolor(640, 400);
    $bg = imagecolorallocate($im, 241, 90, 41);
    imagefilledrectangle($im, 0, 0, 640, 400, $bg);
    for ($i = 0; $i < 400; $i++) {
        imagesetpixel($im, ($i * 7) % 640, $i, imagecolorallocate($im, $i % 255, ($i * 3) % 255, ($i * 5) % 255));
    }
    ob_start();
    imagepng($im);
    $png = (string) ob_get_clean();
    imagedestroy($im);
    $png = str_pad($png, 5000, "\0");

    Http::fake([
        'https://api.microlink.io/*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
    ]);

    $capturer = new PublicFallbackScreenshotCapturer(null, $fakeDns);

    // Public URL succeeds
    $ok = $capturer->capture('https://example.com');
    expect($ok->error)->toBeNull();
    expect($ok->images)->toHaveKey('desktop');
    expect(strlen($ok->images['desktop']))->toBeGreaterThan(4096);

    // Private IP blocked by SSRF guard
    $blocked = $capturer->capture('http://internal.local/admin');
    expect($blocked->images)->toBeEmpty();
    expect($blocked->error)->toBe('unsafe_url');
});

it('promotes fetched og:image to desktop screenshot when live screenshot capture fails', function () {
    Storage::fake('local');
    config()->set('screenshots.disk', 'local');

    $im = imagecreatetruecolor(800, 420);
    imagefilledrectangle($im, 0, 0, 800, 420, imagecolorallocate($im, 20, 40, 80));
    ob_start();
    imagepng($im);
    $png = (string) ob_get_clean();
    imagedestroy($im);

    $fakeFetcher = new class($png) extends SafeFetcher
    {
        public function __construct(private readonly string $bytes) {}

        public function withLimits(?array $allowedContentTypes = null, ?int $maxBytes = null, ?int $totalTimeoutSeconds = null): SafeFetcher
        {
            return $this;
        }

        public function get(string $url): FetchedPage
        {
            return new FetchedPage($url, 200, 'image/png', $this->bytes);
        }
    };

    $missing = ExtractedField::missing();
    $meta = new ExtractedMetadata(
        title: $missing,
        name: $missing,
        description: $missing,
        canonical: $missing,
        lang: $missing,
        favicon: $missing,
        logo: $missing,
        ogTitle: $missing,
        ogDescription: $missing,
        ogImage: new ExtractedField('https://example.com/og.png', 'og', 0.9),
        ogType: $missing,
        twitterCard: $missing,
    );

    $optimizer = new OptimizeImages(new ImageOptimizer, $fakeFetcher);
    $assets = $optimizer->run(99, $meta, ScreenshotResult::failed('fallback_unavailable'));

    expect($assets->screenshots)->toHaveKey('desktop');
    expect($assets->screenshots['desktop']['origin'])->toBe('og_image');
});
