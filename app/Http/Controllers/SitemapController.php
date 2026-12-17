<?php

namespace App\Http\Controllers;

use App\Domain\Admin\Services\Settings;
use App\Domain\Discovery\Jobs\SitemapGenerator;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/** Serves robots.txt, the chunked sitemap index (/sitemap.xml), and individual sitemap chunks (/sitemaps/{file}.xml). */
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
Disallow: /search

Sitemap: {$sitemap}
TXT;
        }

        return response($body."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function index(): Response
    {
        $disk = Storage::disk('local');
        $path = SitemapGenerator::DIR.'/sitemap.xml';

        if (! $disk->exists($path)) {
            (new SitemapGenerator)->handle();
        }

        return $this->xmlResponse((string) $disk->get($path));
    }

    public function all(): Response
    {
        $disk = Storage::disk('local');
        $path = SitemapGenerator::DIR.'/sitemap-all.xml';

        if (! $disk->exists($path)) {
            (new SitemapGenerator)->handle();
        }

        return $this->xmlResponse((string) $disk->get($path));
    }

    public function chunk(string $file): Response
    {
        if (! preg_match('/^(static|products|categories|collections|pages|blog|forum|alternatives)-\d+$/', $file)) {
            abort(404);
        }

        $disk = Storage::disk('local');
        $path = SitemapGenerator::DIR.'/'.$file.'.xml';
        if (! $disk->exists($path)) {
            // If no sitemap has been generated yet, generate once before deciding 404.
            if (! $disk->exists(SitemapGenerator::DIR.'/sitemap.xml')) {
                (new SitemapGenerator)->handle();
            }
            if (! $disk->exists($path)) {
                abort(404);
            }
        }

        return $this->xmlResponse((string) $disk->get($path));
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
