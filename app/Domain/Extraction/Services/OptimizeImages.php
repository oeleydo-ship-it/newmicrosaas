<?php

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Data\AssetsResult;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Data\OptimizedImage;
use App\Domain\Extraction\Exceptions\ImageRejectedException;
use App\Domain\Extraction\Screenshot\ScreenshotResult;
use App\Support\Security\FetchFailedException;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The asset half of the 'capturing' stage: optimizes the screenshots the service returned, fetches up to three logo
 * candidates (logo, og:image, favicon) THROUGH SafeFetcher, re-encodes everything to WebP and stores it privately.
 *
 * Nothing here may fail the extraction: every problem becomes a `skipped` entry. The whole step shares one time budget
 * (default 20s): each fetch gets min(10s, what is left) and nothing starts once less than a second remains.
 */
class OptimizeImages
{
    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/x-icon', 'image/vnd.microsoft.icon'];

    private const MAX_FETCH_SECONDS = 10;

    /** kind => [profile, storage-key kind] */
    private const CANDIDATES = [
        'logo' => ['logo', 'logo'],
        'og_image' => ['og-image', 'og-image'],
        'favicon' => ['favicon', 'favicon'],
    ];

    /** @var callable(): float */
    private $clock;

    /** @param  (callable(): float)|null  $clock  seconds; injectable for tests */
    public function __construct(
        private readonly ImageOptimizer $optimizer,
        private readonly SafeFetcher $fetcher,
        ?callable $clock = null,
        private readonly float $budgetSeconds = 20.0,
        private readonly int $maxCandidates = 3,
    ) {
        $this->clock = $clock ?? fn (): float => hrtime(true) / 1_000_000_000;
    }

    public function run(int $submissionId, ExtractedMetadata $meta, ScreenshotResult $shots): AssetsResult
    {
        $deadline = ($this->clock)() + $this->budgetSeconds;
        $result = new AssetsResult;

        $this->screenshots($submissionId, $shots, $result);
        $this->candidates($submissionId, $meta, $deadline, $result);
        $result->chosenLogo = $this->chooseLogo($result->images);

        // Tier-3 fallback: if live screenshot capture produced no desktop image, promote og:image if fetched.
        if (! isset($result->screenshots['desktop']) && isset($result->images['og_image'])) {
            $og = $result->images['og_image'];
            $result->screenshots['desktop'] = [
                'path' => $og['path'],
                'width' => $og['width'],
                'height' => $og['height'],
                'bytes' => $og['bytes'],
                'mime' => $og['mime'],
                'origin' => 'og_image',
            ];
        }

        return $result;
    }

    private function screenshots(int $id, ScreenshotResult $shots, AssetsResult $result): void
    {
        foreach (['desktop', 'mobile'] as $viewport) {
            $raw = $shots->images[$viewport] ?? null;
            if ($raw === null) {
                continue;
            }
            $kind = "screenshot_{$viewport}";
            $main = null;
            $thumb = null;
            try {
                $main = $this->optimizer->optimize($raw, 'screenshot');
                $thumb = $viewport === 'desktop' ? $this->optimizer->thumbnail($raw, 640) : null;
            } catch (ImageRejectedException $e) {
                // Fallback for production servers whose GD lacks WebP support or hits memory limits:
                // store the verified PNG/JPEG/WebP screenshot bytes directly.
                $fallback = $this->rawRasterFallback($raw);
                if ($fallback === null) {
                    $result->skipped[] = ['kind' => $kind, 'url' => null, 'reason' => $e->reason];

                    continue;
                }
                $main = $fallback;
            }
            if (($stored = $this->store($id, "screenshot-{$viewport}", $main)) === null) {
                $result->skipped[] = ['kind' => $kind, 'url' => null, 'reason' => 'storage_failed'];

                continue;
            }
            $result->screenshots[$viewport] = $stored;
            if ($thumb !== null) {
                if (($t = $this->store($id, 'screenshot-desktop-thumb', $thumb)) !== null) {
                    $result->screenshots['desktop_thumb'] = $t;
                } else {
                    $result->skipped[] = ['kind' => 'screenshot_desktop_thumb', 'url' => null, 'reason' => 'storage_failed'];
                }
            }
        }
    }

    private function candidates(int $id, ExtractedMetadata $meta, float $deadline, AssetsResult $result): void
    {
        $urls = ['logo' => $meta->logo->value, 'og_image' => $meta->ogImage->value, 'favicon' => $meta->favicon->value];
        $seen = [];
        $n = 0;
        foreach (self::CANDIDATES as $kind => [$profile, $keyKind]) {
            $url = $urls[$kind];
            if (! is_string($url) || $url === '' || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            if ($n >= $this->maxCandidates) {
                break;
            }
            $n++;
            $short = mb_substr($url, 0, 500);

            if ($this->looksLikeSvg($url)) {
                $result->skipped[] = ['kind' => $kind, 'url' => $short, 'reason' => 'svg_not_supported'];

                continue;
            }
            $remaining = $deadline - ($this->clock)();
            if ($remaining < 1.0) {
                $result->skipped[] = ['kind' => $kind, 'url' => $short, 'reason' => 'budget_exhausted'];

                continue;
            }

            try {
                $page = $this->fetcher
                    ->withLimits(self::IMAGE_TYPES, 2 * 1024 * 1024, (int) floor(min(self::MAX_FETCH_SECONDS, $remaining)))
                    ->get($url);
                $image = $this->optimizer->optimize($page->body, $profile);
            } catch (UnsafeUrlException $e) {
                $result->skipped[] = ['kind' => $kind, 'url' => $short, 'reason' => $e->reason === 'bad_content_type' ? 'unsupported_content_type' : $e->reason];

                continue;
            } catch (FetchFailedException $e) {
                $result->skipped[] = ['kind' => $kind, 'url' => $short, 'reason' => $e->reason];

                continue;
            } catch (ImageRejectedException $e) {
                $result->skipped[] = ['kind' => $kind, 'url' => $short, 'reason' => $e->reason];

                continue;
            } catch (Throwable) {
                $result->skipped[] = ['kind' => $kind, 'url' => $short, 'reason' => 'fetch_error'];

                continue;
            }

            if (($stored = $this->store($id, $keyKind, $image)) === null) {
                $result->skipped[] = ['kind' => $kind, 'url' => $short, 'reason' => 'storage_failed'];

                continue;
            }
            $result->images[$kind] = $stored + ['source_url' => $short];
        }
    }

    /** Prefer a logo >=128px, then an og image >=128px, then the favicon, then whatever is left (logo, og image). */
    private function chooseLogo(array $images): ?array
    {
        $big = fn (string $k) => isset($images[$k]) && min($images[$k]['width'], $images[$k]['height']) >= 128;

        return match (true) {
            $big('logo') => ['kind' => 'logo', 'reason' => 'logo_at_least_128px'],
            $big('og_image') => ['kind' => 'og_image', 'reason' => 'og_image_fallback'],
            isset($images['favicon']) => ['kind' => 'favicon', 'reason' => 'favicon_fallback'],
            isset($images['logo']) => ['kind' => 'logo', 'reason' => 'small_logo_fallback'],
            isset($images['og_image']) => ['kind' => 'og_image', 'reason' => 'small_og_image_fallback'],
            default => null,
        };
    }

    private function looksLikeSvg(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return (bool) preg_match('/\.svgz?$/i', $path);
    }

    /** @return array{path: string, width: int, height: int, bytes: int, mime: string}|null */
    private function store(int $submissionId, string $kind, OptimizedImage $image): ?array
    {
        $ext = match ($image->mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            default => 'webp',
        };
        $path = sprintf('submissions/%d/%s-%s.%s', $submissionId, $kind, substr($image->sha256, 0, 16), $ext);
        try {
            $ok = Storage::disk((string) config('screenshots.disk'))->put($path, $image->bytes, ['visibility' => 'private', 'mimetype' => $image->mime]);
        } catch (Throwable) {
            return null;
        }

        return $ok === false ? null : ['path' => $path, 'width' => $image->width, 'height' => $image->height, 'bytes' => $image->size(), 'mime' => $image->mime];
    }

    private function rawRasterFallback(string $raw): ?OptimizedImage
    {
        $mime = match (true) {
            str_starts_with($raw, "\x89PNG\r\n\x1a\n") => 'image/png',
            str_starts_with($raw, "\xFF\xD8\xFF") => 'image/jpeg',
            strlen($raw) > 12 && str_starts_with($raw, 'RIFF') && substr($raw, 8, 4) === 'WEBP' => 'image/webp',
            default => null,
        };
        if ($mime === null) {
            return null;
        }
        $info = @getimagesizefromstring($raw);
        $w = is_array($info) && ($info[0] ?? 0) > 0 ? (int) $info[0] : 1280;
        $h = is_array($info) && ($info[1] ?? 0) > 0 ? (int) $info[1] : 800;

        return new OptimizedImage($raw, $w, $h, $mime);
    }
}
