<?php

namespace App\Domain\Catalog\Presenters;

use App\Domain\Catalog\Models\Product;

class ProductCardPresenter
{
    /** Only http(s) URLs may ever reach an href. */
    public static function safeUrl(?string $url): ?string
    {
        if ($url === null || ! preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) && parse_url($url, PHP_URL_HOST) ? $url : null;
    }

    public static function logoUrl(?string $path): ?string
    {
        return $path ? '/storage/'.ltrim($path, '/') : null;
    }

    /** Relations `categories` (and optionally `tags`) should be eager-loaded by the caller. */
    public static function card(Product $p): array
    {
        $card = [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'tagline' => $p->tagline,
            'logo_url' => self::logoUrl($p->logo_path),
            'website_url' => self::safeUrl($p->website_url),
            'pricing_model' => $p->pricing_model,
            'votes_count' => $p->votes_count,
            'rating_avg' => $p->rating_avg !== null ? (float) $p->rating_avg : null,
            'reviews_count' => $p->reviews_count,
            'is_featured' => $p->is_featured,
            'category' => $p->categories->first()?->only(['name', 'slug']),
        ];

        if ($p->relationLoaded('tags')) {
            $card['tags'] = $p->tags->map->only(['name', 'slug'])->values()->all();
        }

        return $card;
    }
}
