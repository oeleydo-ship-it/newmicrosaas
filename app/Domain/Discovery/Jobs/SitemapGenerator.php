<?php

namespace App\Domain\Discovery\Jobs;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\Page;
use App\Domain\Discovery\Models\ProductCollection;
use App\Domain\Forum\Models\ForumPost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Generates chunked XML sitemaps and a sitemap index under storage/app/sitemaps/.
 * Includes ONLY published products, categories, and public collections (never drafts or private collections).
 */
class SitemapGenerator implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const DIR = 'sitemaps';

    public function __construct(public readonly int $chunkSize = 5000) {}

    /** @return list<string> generated chunk filenames */
    public function handle(): array
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIR);

        // Remove stale chunks before regenerating.
        foreach ($disk->files(self::DIR) as $existing) {
            if (str_ends_with($existing, '.xml')) {
                $disk->delete($existing);
            }
        }

        $chunkSize = max(1, min($this->chunkSize, 50000));
        $chunks = [];
        $allUrls = [];
        $record = function (string $file, array $urls) use ($disk, &$chunks, &$allUrls): void {
            $this->writeUrlSet($disk, $file, $urls);
            $chunks[] = $file;
            foreach ($urls as $u) {
                $allUrls[] = $u;
            }
        };

        // 1. Static core pages.
        $staticUrls = [
            ['loc' => rtrim(url('/'), '/').'/', 'lastmod' => now()->toAtomString()],
            ['loc' => url('/products'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/categories'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/launches'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/deals'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/tools'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/tools/uptime-checker'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/tools/seo-checker'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/alternatives'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/collections'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/blog'), 'lastmod' => now()->toAtomString()],
            ['loc' => url('/forum'), 'lastmod' => now()->toAtomString()],
        ];
        $record('static-1.xml', $staticUrls);

        // 2. Published products (chunked).
        $pChunk = 0;
        Product::query()
            ->where('status', ProductStatus::Published->value)
            ->orderBy('id')
            ->select(['id', 'slug', 'updated_at'])
            ->chunkById($chunkSize, function ($rows) use (&$pChunk, $record) {
                $pChunk++;
                $file = "products-{$pChunk}.xml";
                $urls = [];
                foreach ($rows as $p) {
                    $urls[] = [
                        'loc' => url("/products/{$p->slug}"),
                        'lastmod' => $p->updated_at?->toAtomString(),
                    ];
                }
                $record($file, $urls);
            });

        // 3. Categories (chunked).
        $cChunk = 0;
        Category::query()
            ->orderBy('id')
            ->select(['id', 'slug', 'updated_at'])
            ->chunkById($chunkSize, function ($rows) use (&$cChunk, $record) {
                $cChunk++;
                $file = "categories-{$cChunk}.xml";
                $urls = [];
                foreach ($rows as $c) {
                    $urls[] = [
                        'loc' => url("/categories/{$c->slug}"),
                        'lastmod' => $c->updated_at?->toAtomString(),
                    ];
                }
                $record($file, $urls);
            });

        // 4. Public collections ONLY (never private collections).
        $colChunk = 0;
        ProductCollection::query()
            ->where('is_public', true)
            ->orderBy('id')
            ->select(['id', 'slug', 'updated_at'])
            ->chunkById($chunkSize, function ($rows) use (&$colChunk, $record) {
                $colChunk++;
                $file = "collections-{$colChunk}.xml";
                $urls = [];
                foreach ($rows as $c) {
                    $urls[] = [
                        'loc' => url("/collections/{$c->slug}"),
                        'lastmod' => $c->updated_at?->toAtomString(),
                    ];
                }
                $record($file, $urls);
            });

        // 5. Published CMS pages (excluding noindex).
        $pgChunk = 0;
        Page::query()
            ->published()
            ->where('noindex', false)
            ->orderBy('id')
            ->select(['id', 'slug', 'updated_at'])
            ->chunkById($chunkSize, function ($rows) use (&$pgChunk, $record) {
                $pgChunk++;
                $file = "pages-{$pgChunk}.xml";
                $urls = [];
                foreach ($rows as $pg) {
                    $urls[] = [
                        'loc' => url($pg->publicUrl()),
                        'lastmod' => $pg->updated_at?->toAtomString(),
                    ];
                }
                $record($file, $urls);
            });

        // 6. Published Blog posts (excluding noindex).
        $bChunk = 0;
        BlogPost::query()
            ->published()
            ->where('noindex', false)
            ->orderBy('id')
            ->select(['id', 'slug', 'updated_at'])
            ->chunkById($chunkSize, function ($rows) use (&$bChunk, $record) {
                $bChunk++;
                $file = "blog-{$bChunk}.xml";
                $urls = [];
                foreach ($rows as $bp) {
                    $urls[] = [
                        'loc' => url("/blog/{$bp->slug}"),
                        'lastmod' => $bp->updated_at?->toAtomString(),
                    ];
                }
                $record($file, $urls);
            });

        // 7. Public Forum threads (non-hidden).
        $fChunk = 0;
        ForumPost::query()
            ->whereNull('hidden_at')
            ->orderBy('id')
            ->select(['id', 'slug', 'updated_at'])
            ->chunkById($chunkSize, function ($rows) use (&$fChunk, $record) {
                $fChunk++;
                $file = "forum-{$fChunk}.xml";
                $urls = [];
                foreach ($rows as $fp) {
                    $urls[] = [
                        'loc' => url("/forum/{$fp->slug}"),
                        'lastmod' => $fp->updated_at?->toAtomString(),
                    ];
                }
                $record($file, $urls);
            });

        // 8. Programmatic "Alternative To" tool pages.
        $altSlugs = [];
        Product::query()
            ->where('status', ProductStatus::Published->value)
            ->whereNotNull('alternatives_to')
            ->select(['alternatives_to', 'updated_at'])
            ->get()
            ->each(function (Product $p) use (&$altSlugs) {
                foreach ((array) ($p->alternatives_to ?? []) as $tool) {
                    $slug = Str::slug(trim((string) $tool));
                    if ($slug !== '') {
                        $ts = $p->updated_at?->toAtomString();
                        if (! isset($altSlugs[$slug]) || ($ts !== null && $ts > $altSlugs[$slug])) {
                            $altSlugs[$slug] = $ts;
                        }
                    }
                }
            });
        if ($altSlugs !== []) {
            $altUrls = [];
            foreach ($altSlugs as $slug => $lastmod) {
                $altUrls[] = [
                    'loc' => url("/alternatives/{$slug}"),
                    'lastmod' => $lastmod,
                ];
            }
            $record('alternatives-1.xml', $altUrls);
        }

        // 9. Write flat combined sitemap (up to 50,000 URLs) for single-file submission (/sitemap-all.xml).
        $this->writeUrlSet($disk, 'sitemap-all.xml', array_slice($allUrls, 0, 50000));

        // 10. Write sitemap index (/sitemap.xml).
        $now = now()->toAtomString();
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<sitemapindex xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($chunks as $file) {
            $loc = htmlspecialchars(url('/sitemaps/'.$file), ENT_XML1, 'UTF-8');
            $xml .= "  <sitemap><loc>{$loc}</loc><lastmod>{$now}</lastmod></sitemap>\n";
        }
        $xml .= "</sitemapindex>\n";
        $disk->put(self::DIR.'/sitemap.xml', $xml);

        return $chunks;
    }

    /**
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $disk
     * @param  list<array{loc: string, lastmod: ?string}>  $urls
     */
    private function writeUrlSet($disk, string $filename, array $urls): void
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($urls as $u) {
            $loc = htmlspecialchars($u['loc'], ENT_XML1, 'UTF-8');
            $lastmod = $u['lastmod'] ? '<lastmod>'.htmlspecialchars($u['lastmod'], ENT_XML1, 'UTF-8').'</lastmod>' : '';
            $xml .= "  <url><loc>{$loc}</loc>{$lastmod}</url>\n";
        }
        $xml .= "</urlset>\n";
        $disk->put(self::DIR.'/'.$filename, $xml);
    }
}
