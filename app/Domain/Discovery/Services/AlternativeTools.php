<?php

namespace App\Domain\Discovery\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Every generated /alternatives/{tool} page: the tools that published products name in `alternatives_to`.
 * The sitemap and all links to these pages read from here, so a new tool page is linked from the hub, from the products
 * that name it and from related tool pages as soon as it exists.
 */
final class AlternativeTools
{
    private const KEY = 'alternatives:tools:v1';

    private const TTL = 600;

    /** @return array<string, array{name: string, slug: string, lastmod: ?string, categories: list<int>}> keyed by slug, A-Z */
    public static function all(): array
    {
        return Cache::remember(self::KEY, self::TTL, self::compute(...));
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }

    /** The address of a tool's page. Always use this: "Copy.ai" is "copyai", not "copy-ai". */
    public static function slug(string $tool): string
    {
        return Str::slug(trim($tool));
    }

    public static function compute(): array
    {
        $tools = [];
        Product::query()
            ->where('status', ProductStatus::Published->value)
            ->whereNotNull('alternatives_to')
            ->with('categories:id')
            ->orderByDesc('votes_count')
            ->orderByDesc('id')
            ->get(['id', 'alternatives_to', 'published_at', 'content_updated_at'])
            ->each(function (Product $p) use (&$tools) {
                $date = ($p->content_updated_at ?? $p->published_at)?->toAtomString();
                foreach (self::links((array) $p->alternatives_to) as ['name' => $name, 'slug' => $slug]) {
                    $tools[$slug] ??= ['name' => $name, 'slug' => $slug, 'lastmod' => null, 'categories' => []];
                    $tools[$slug]['lastmod'] = max($tools[$slug]['lastmod'], $date);
                    $tools[$slug]['categories'] = array_values(array_unique([...$tools[$slug]['categories'], ...$p->categories->pluck('id')->all()]));
                }
            });
        uasort($tools, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']) ?: strcmp($a['slug'], $b['slug']));

        return $tools;
    }

    /**
     * Links for a list of tool names, in the same order.
     *
     * @param  array<mixed>  $names
     * @return list<array{name: string, slug: string}>
     */
    public static function links(array $names): array
    {
        $links = [];
        foreach ($names as $name) {
            $slug = is_string($name) ? self::slug($name) : '';
            if ($slug !== '') {
                $links[$slug] ??= ['name' => trim($name), 'slug' => $slug];
            }
        }

        return array_values($links);
    }

    /**
     * Other tool pages to link from one: most shared categories first, then the next ones A-Z (wrapping round), so
     * links spread over all pages instead of piling up on the first letters.
     *
     * @return list<array{name: string, slug: string}>
     */
    public static function related(string $slug, int $limit = 12): array
    {
        $tools = array_values(self::all());
        $position = array_search($slug, array_column($tools, 'slug'), true);
        $categories = $position === false ? [] : $tools[$position]['categories'];
        $rest = $position === false ? $tools : [...array_slice($tools, $position + 1), ...array_slice($tools, 0, $position)];
        $shared = fn (array $tool): int => count(array_intersect($tool['categories'], $categories));
        usort($rest, fn (array $a, array $b) => $shared($b) <=> $shared($a));

        return array_map(fn (array $t) => ['name' => $t['name'], 'slug' => $t['slug']], array_slice($rest, 0, $limit));
    }

    /** The existing page for an address that differs only in its hyphens ("copy-ai" for "copyai"), or null. */
    public static function sameNameSlug(string $slug): ?string
    {
        foreach (self::all() as $tool) {
            if ($tool['slug'] !== $slug && str_replace('-', '', $tool['slug']) === str_replace('-', '', $slug)) {
                return $tool['slug'];
            }
        }

        return null;
    }
}
