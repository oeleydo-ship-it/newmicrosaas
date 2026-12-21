<?php

namespace App\Domain\Content\Automation;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\Page;

/** Real pages of this site an article may link to, and the check that a link leads to one. */
class InternalLinks
{
    private const FIXED = ['/' => 'Home', '/discover' => 'Discover products', '/launches' => 'Product launches', '/blog' => 'Blog', '/alternatives' => 'Alternatives', '/compare' => 'Compare products'];

    /** @return list<array{url: string, title: string, note: string}> best matches first */
    public function candidates(string $topic, ?int $exceptPostId = null, int $limit = 14): array
    {
        $scored = [];
        $add = function (string $url, string $title, string $note, float $bonus = 0) use (&$scored, $topic) {
            $scored[] = ['score' => TextSimilarity::score($topic, $title.' '.$note) + $bonus, 'url' => $url, 'title' => $title, 'note' => mb_substr($note, 0, 140)];
        };
        $published = ProductStatus::Published->value;
        BlogPost::query()->published()->where('noindex', false)->when($exceptPostId, fn ($q) => $q->whereKeyNot($exceptPostId))
            ->latest('published_at')->limit(300)->get(['id', 'title', 'slug', 'excerpt'])
            ->each(fn (BlogPost $p) => $add('/blog/'.$p->slug, $p->title, (string) $p->excerpt, 0.05));
        Product::query()->where('status', $published)->orderByDesc('votes_count')->limit(300)->get(['id', 'name', 'slug', 'tagline', 'pricing_model'])
            ->each(function (Product $p) use ($add) {
                $pricing = $p->pricing_model instanceof \BackedEnum ? $p->pricing_model->value : (string) $p->pricing_model;
                $add('/products/'.$p->slug, $p->name, trim($p->tagline.($pricing !== '' ? " ({$pricing})" : '')));
            });
        Category::query()->whereHas('products', fn ($q) => $q->where('status', $published))->limit(200)->get(['id', 'name', 'slug'])
            ->each(fn (Category $c) => $add('/categories/'.$c->slug, $c->name, 'Product category', 0.03));
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        $out = array_map(fn ($c) => ['url' => $c['url'], 'title' => $c['title'], 'note' => $c['note']], array_slice($scored, 0, $limit));
        foreach (['/discover', '/launches'] as $url) {
            $out[] = ['url' => $url, 'title' => self::FIXED[$url], 'note' => 'Site section'];
        }

        return $out;
    }

    /** Site-relative form of a link to this site, or null when it leads elsewhere. */
    public static function relative(string $href): ?string
    {
        $href = trim($href);
        if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
            return $href;
        }
        $bare = fn (?string $host): string => (string) preg_replace('/^www\./', '', strtolower((string) $host));
        $host = $bare(parse_url($href, PHP_URL_HOST) ?: '');
        if ($host === '' || $host !== $bare(parse_url((string) config('app.url'), PHP_URL_HOST) ?: '')) {
            return null;
        }
        $query = parse_url($href, PHP_URL_QUERY);

        return (parse_url($href, PHP_URL_PATH) ?: '/').($query ? '?'.$query : '');
    }

    public function exists(string $path): bool
    {
        $path = '/'.trim((string) parse_url($path, PHP_URL_PATH), '/');
        if (isset(self::FIXED[$path])) {
            return true;
        }
        if (! preg_match('#^/(blog|products|categories|p)/([a-z0-9][a-z0-9-]*)$#', $path, $m)) {
            return false;
        }

        return match ($m[1]) {
            'blog' => BlogPost::query()->published()->where('slug', $m[2])->exists(),
            'products' => Product::query()->where('status', ProductStatus::Published->value)->where('slug', $m[2])->exists(),
            'categories' => Category::query()->where('slug', $m[2])->exists(),
            'p' => Page::query()->where('status', 'published')->where('slug', $m[2])->exists(),
        };
    }
}
