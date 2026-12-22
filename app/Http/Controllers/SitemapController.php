<?php

namespace App\Http\Controllers;

use App\Domain\Admin\Services\Settings;
use App\Domain\Discovery\Jobs\SitemapGenerator;
use App\Domain\Indexing\Services\IndexingSettings;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Serves robots.txt, the chunked sitemap index (/sitemap.xml), and individual sitemap chunks (/sitemaps/{file}.xml).
 * Sitemaps are rebuilt on request when older than 6 hours or after content changed (SitemapGenerator::markStale).
 */
class SitemapController extends Controller
{
    public function robots(Settings $settings): Response
    {
        $sitemap = url('/sitemap.xml');
        $custom = trim((string) $settings->get('seo_robots_txt', ''));

        if ($custom !== '') {
            $body = $custom;
            if (! preg_match('/^sitemap\s*:/im', $body)) {
                $body .= "\n\nSitemap: {$sitemap}";
            }
        } else {
            $body = <<<TXT
User-agent: *
Allow: /
Disallow: /admin
Disallow: /dashboard
Disallow: /owner
Disallow: /login
Disallow: /register
Disallow: /api
Disallow: /random

Sitemap: {$sitemap}
TXT;
        }

        return response($body."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function indexNowKey(string $key, IndexingSettings $settings): Response
    {
        $expected = $settings->indexNowKey();
        abort_unless($expected !== null && hash_equals($expected, $key), 404);

        return response($expected, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'X-Robots-Tag' => 'noindex']);
    }

    public function index(): Response
    {
        $this->ensureFresh();

        return $this->xmlResponse((string) Storage::disk('local')->get(SitemapGenerator::DIR.'/sitemap.xml'));
    }

    public function all(): Response
    {
        $this->ensureFresh();

        return $this->xmlResponse((string) Storage::disk('local')->get(SitemapGenerator::DIR.'/sitemap-all.xml'));
    }

    public function chunk(string $file): Response
    {
        $sections = implode('|', SitemapGenerator::sectionNames());
        if (! preg_match('/^('.$sections.')-\d+$/', $file)) {
            abort(404);
        }

        $this->ensureFresh();

        $disk = Storage::disk('local');
        $path = SitemapGenerator::DIR.'/'.$file.'.xml';
        if (! $disk->exists($path)) {
            abort(404);
        }

        return $this->xmlResponse((string) $disk->get($path));
    }

    /** Rebuild once (one request at a time) when the sitemap is missing, older than 6 hours or stale. */
    private function ensureFresh(): void
    {
        if (! SitemapGenerator::needsRegeneration()) {
            return;
        }

        $hasFiles = Storage::disk('local')->exists(SitemapGenerator::DIR.'/sitemap.xml');
        $lock = Cache::lock('sitemap:regenerate', 120);
        // With files on disk, a concurrent request serves the current version instead of waiting.
        if ($hasFiles ? $lock->get() : $lock->block(60)) {
            try {
                if (SitemapGenerator::needsRegeneration()) {
                    (new SitemapGenerator)->handle();
                }
            } finally {
                $lock->release();
            }
        }
    }

    private function xmlResponse(string $xml): Response
    {
        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Content-Length' => (string) strlen($xml),
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex, follow',
        ]);
    }
}
