<?php

namespace App\Http\Controllers;

use App\Domain\Discovery\Jobs\SitemapGenerator;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/** Serves robots.txt, the chunked sitemap index (/sitemap.xml), and individual sitemap chunks (/sitemaps/{file}.xml). */
class SitemapController extends Controller
{
    public function robots(): Response
    {
        $sitemap = url('/sitemap.xml');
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

        return response($body."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function index(): Response
    {
        $disk = Storage::disk('local');
        $path = SitemapGenerator::DIR.'/sitemap.xml';

        if (! $disk->exists($path)) {
            (new SitemapGenerator)->handle();
        }

        return response((string) $disk->get($path), 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function chunk(string $file): Response
    {
        if (! preg_match('/^(static|products|categories|collections|pages|blog)-\d+$/', $file)) {
            abort(404);
        }

        $disk = Storage::disk('local');
        $path = SitemapGenerator::DIR.'/'.$file.'.xml';
        if (! $disk->exists($path)) {
            abort(404);
        }

        return response((string) $disk->get($path), 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
