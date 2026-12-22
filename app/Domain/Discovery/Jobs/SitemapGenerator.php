<?php

namespace App\Domain\Discovery\Jobs;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\Page;
use App\Domain\Discovery\Models\ProductCollection;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Domain\Forum\Support\ForumSeo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Generates chunked XML sitemaps and a sitemap index under storage/app/sitemaps/.
 * Includes ONLY indexable URLs: published products, categories with published products, public collections,
 * indexable CMS/blog pages, forum topics with threads, and visible, unlocked, non-thin forum threads.
 * Every <url> carries <changefreq> and <priority>, and <lastmod> wherever the date is known: Google only trusts dates
 * that match real changes, so hub pages without one go without, and votes or views do not count as a change.
 *
 * Freshness: SitemapController regenerates when the files are older than MAX_AGE_SECONDS or after
 * markStale() (called when threads, topics, listings, categories or posts change; see AppServiceProvider).
 * New sections (e.g. idea pages) plug in through registerSource() without touching this class.
 */
class SitemapGenerator implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const DIR = 'sitemaps';

    public const MAX_AGE_SECONDS = 6 * 3600;

    private const STALE_KEY = 'sitemap:stale_at';

    private const GENERATED_KEY = 'sitemap:generated_at';

    /** @var array<string, callable(): iterable<array{loc: string, lastmod?: ?string, changefreq?: string, priority?: float}>> */
    private static array $sources = [];

    /**
     * Add a section (e.g. "ideas") to the sitemap. The callback yields URL rows; they are written to
     * "{name}-N.xml" chunks. Names are lowercase letters only (they are part of the chunk URL).
     */
    public static function registerSource(string $name, callable $urls): void
    {
        if (! preg_match('/^[a-z]+$/', $name)) {
            throw new \InvalidArgumentException('Sitemap source names are lowercase letters only.');
        }
        self::$sources[$name] = $urls;
    }

    /** @return list<string> */
    public static function sectionNames(): array
    {
        return [...['static', 'products', 'categories', 'collections', 'pages', 'blog', 'forumtopics', 'forum', 'alternatives'], ...array_keys(self::$sources)];
    }

    /** Something indexable changed: the next sitemap request regenerates. */
    public static function markStale(): void
    {
        Cache::forever(self::STALE_KEY, (float) now()->format('U.u'));
    }

    /** True when there is no sitemap yet, it is older than MAX_AGE_SECONDS, or content changed after it was built. */
    public static function needsRegeneration(): bool
    {
        if (! Storage::disk('local')->exists(self::DIR.'/sitemap.xml')) {
            return true;
        }
        $generatedAt = (float) Cache::get(self::GENERATED_KEY, 0);
        if ($generatedAt === 0.0) {
            $generatedAt = (float) Storage::disk('local')->lastModified(self::DIR.'/sitemap.xml');
        }

        return (float) now()->format('U.u') - $generatedAt > self::MAX_AGE_SECONDS
            || (float) Cache::get(self::STALE_KEY, 0) > $generatedAt;
    }

    public function __construct(public readonly int $chunkSize = 5000) {}

    /** @return list<string> generated chunk filenames */
    public function handle(): array
    {
        $startedAt = (float) now()->format('U.u');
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
            $dates = array_filter(array_column($urls, 'lastmod'));
            $chunks[$file] = $dates === [] ? null : max($dates);
            foreach ($urls as $u) {
                $allUrls[] = $u;
            }
        };

        // 1. Static core pages (public, crawlable hubs; /submit needs an account so it is not listed).
        $static = fn (string $path, string $freq, float $priority) => ['loc' => $path === '/' ? rtrim(url('/'), '/').'/' : url($path), 'changefreq' => $freq, 'priority' => $priority];
        $staticUrls = [
            $static('/', 'daily', 1.0),
            $static('/forum', 'hourly', 0.9),
            $static('/products', 'daily', 0.9),
            $static('/launches', 'daily', 0.8),
            $static('/categories', 'weekly', 0.8),
            $static('/deals', 'daily', 0.7),
            $static('/alternatives', 'weekly', 0.6),
            $static('/collections', 'weekly', 0.6),
            $static('/blog', 'weekly', 0.6),
            $static('/tools', 'monthly', 0.5),
            $static('/tools/uptime-checker', 'monthly', 0.5),
            $static('/tools/seo-checker', 'monthly', 0.5),
            $static('/tools/site-scan', 'monthly', 0.5),
            $static('/tools/utm-builder', 'monthly', 0.4),
            $static('/tools/contrast-checker', 'monthly', 0.4),
            $static('/newsletter/sponsor', 'monthly', 0.3),
        ];
        $record('static-1.xml', $staticUrls);

        // 2. Published products (chunked).
        $pChunk = 0;
        Product::query()
            ->where('status', ProductStatus::Published->value)
            ->orderBy('id')
            ->select(['id', 'slug', 'published_at', 'created_at', 'content_updated_at'])
            ->chunkById($chunkSize, function ($rows) use (&$pChunk, $record) {
                $pChunk++;
                $file = "products-{$pChunk}.xml";
                $urls = [];
                foreach ($rows as $p) {
                    $urls[] = [
                        'loc' => url("/products/{$p->slug}"),
                        'lastmod' => ($p->content_updated_at ?? $p->published_at ?? $p->created_at)?->toAtomString(),
                        'changefreq' => 'weekly',
                        'priority' => 0.8,
                    ];
                }
                $record($file, $urls);
            });

        // 3. Categories with at least one published product (empty ones are noindex, so not listed).
        $cChunk = 0;
        Category::query()
            ->whereHas('products', fn ($q) => $q->where('products.status', ProductStatus::Published->value))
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
                        'changefreq' => 'daily',
                        'priority' => 0.7,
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
                        'changefreq' => 'weekly',
                        'priority' => 0.5,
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
                        'changefreq' => 'monthly',
                        'priority' => 0.4,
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
            ->select(['id', 'slug', 'updated_at', 'content_updated_at'])
            ->chunkById($chunkSize, function ($rows) use (&$bChunk, $record) {
                $bChunk++;
                $file = "blog-{$bChunk}.xml";
                $urls = [];
                foreach ($rows as $bp) {
                    $urls[] = [
                        'loc' => url("/blog/{$bp->slug}"),
                        'lastmod' => ($bp->content_updated_at ?? $bp->updated_at)?->toAtomString(),
                        'changefreq' => 'monthly',
                        'priority' => 0.6,
                    ];
                }
                $record($file, $urls);
            });

        // 7a. Forum topic hubs that have at least one visible thread; lastmod is the newest thread activity.
        $topicUrls = [];
        ForumTopic::query()
            ->select(['forum_topics.id', 'forum_topics.slug'])
            ->selectSub(
                ForumPost::query()->selectRaw('MAX(COALESCE(content_updated_at, created_at))')
                    ->whereColumn('forum_posts.topic_id', 'forum_topics.id')->whereNull('hidden_at'),
                'last_activity_at'
            )
            ->whereHas('posts', fn ($q) => $q->whereNull('hidden_at'))
            ->orderBy('forum_topics.id')
            ->get()
            ->each(function ($t) use (&$topicUrls) {
                $topicUrls[] = [
                    'loc' => url("/forum/t/{$t->slug}"),
                    'lastmod' => $t->last_activity_at ? \Illuminate\Support\Carbon::parse($t->last_activity_at)->toAtomString() : null,
                    'changefreq' => 'daily',
                    'priority' => 0.7,
                ];
            });
        if ($topicUrls !== []) {
            $record('forumtopics-1.xml', $topicUrls);
        }

        // 7b. Forum threads: visible, not locked, not thin (ForumSeo::isThinPost, the same rule that noindexes them).
        $fChunk = 0;
        ForumPost::query()
            ->whereNull('hidden_at')
            ->where('is_locked', false)
            ->orderBy('id')
            ->select(['id', 'slug', 'body', 'image_url', 'video_url', 'link_url', 'comments_count', 'created_at', 'content_updated_at'])
            ->chunkById($chunkSize, function ($rows) use (&$fChunk, $record) {
                $urls = [];
                foreach ($rows as $fp) {
                    if (ForumSeo::isThinPost($fp)) {
                        continue;
                    }
                    $modified = $fp->content_updated_at ?? $fp->created_at;
                    $fresh = $modified?->gt(now()->subDays(7)) ?? false;
                    $urls[] = [
                        'loc' => url("/forum/{$fp->slug}"),
                        'lastmod' => $modified?->toAtomString(),
                        'changefreq' => $fresh ? 'daily' : 'weekly',
                        'priority' => (int) $fp->comments_count >= 5 ? 0.7 : 0.6,
                    ];
                }
                if ($urls !== []) {
                    $fChunk++;
                    $record("forum-{$fChunk}.xml", $urls);
                }
            });

        // 8. Programmatic "Alternative To" tool pages.
        $altSlugs = [];
        Product::query()
            ->where('status', ProductStatus::Published->value)
            ->whereNotNull('alternatives_to')
            ->select(['alternatives_to', 'published_at', 'content_updated_at'])
            ->get()
            ->each(function (Product $p) use (&$altSlugs) {
                foreach ((array) ($p->alternatives_to ?? []) as $tool) {
                    $slug = Str::slug(trim((string) $tool));
                    if ($slug !== '') {
                        $ts = ($p->content_updated_at ?? $p->published_at)?->toAtomString();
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
                    'changefreq' => 'weekly',
                    'priority' => 0.5,
                ];
            }
            $record('alternatives-1.xml', $altUrls);
        }

        // 9. Registered sections (future: micro-SaaS idea pages, etc.).
        foreach (self::$sources as $name => $source) {
            $rows = [];
            foreach ($source() as $row) {
                $rows[] = $row;
            }
            foreach (array_chunk($rows, $chunkSize) as $i => $rowsChunk) {
                $record($name.'-'.($i + 1).'.xml', $rowsChunk);
            }
        }

        // 10. Write flat combined sitemap (up to 50,000 URLs) for single-file submission (/sitemap-all.xml).
        $this->writeUrlSet($disk, 'sitemap-all.xml', array_slice($allUrls, 0, 50000));

        // 11. Write sitemap index (/sitemap.xml).
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<sitemapindex xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($chunks as $file => $modified) {
            $loc = htmlspecialchars(url('/sitemaps/'.$file), ENT_XML1, 'UTF-8');
            $xml .= "  <sitemap><loc>{$loc}</loc>".($modified ? "<lastmod>{$modified}</lastmod>" : '')."</sitemap>\n";
        }
        $xml .= "</sitemapindex>\n";
        $disk->put(self::DIR.'/sitemap.xml', $xml);

        // Changes that happened while we were generating keep the stale flag (they may not be included).
        Cache::forever(self::GENERATED_KEY, $startedAt);

        return array_keys($chunks);
    }

    /**
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $disk
     * @param  list<array{loc: string, lastmod?: ?string, changefreq?: string, priority?: float}>  $urls
     */
    private function writeUrlSet($disk, string $filename, array $urls): void
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($urls as $u) {
            $loc = htmlspecialchars($u['loc'], ENT_XML1, 'UTF-8');
            $lastmod = ($u['lastmod'] ?? null) ? '<lastmod>'.htmlspecialchars($u['lastmod'], ENT_XML1, 'UTF-8').'</lastmod>' : '';
            $freq = in_array($u['changefreq'] ?? null, ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'], true)
                ? "<changefreq>{$u['changefreq']}</changefreq>" : '';
            $priority = isset($u['priority']) ? '<priority>'.number_format(max(0.0, min(1.0, (float) $u['priority'])), 1).'</priority>' : '';
            $xml .= "  <url><loc>{$loc}</loc>{$lastmod}{$freq}{$priority}</url>\n";
        }
        $xml .= "</urlset>\n";
        $disk->put(self::DIR.'/'.$filename, $xml);
    }
}
