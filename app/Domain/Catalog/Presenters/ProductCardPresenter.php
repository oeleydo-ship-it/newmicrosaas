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
        if (! $path) {
            return null;
        }
        // Static files shipped in public/ (seeded brand logos at /brand-logos/{slug}.png) or absolute URLs.
        if (str_starts_with($path, '/') || str_starts_with($path, 'https://') || str_starts_with($path, 'http://')) {
            return $path;
        }
        // Approved submissions publish their images under products/{id}/ (private disk, streamed by MediaController).
        $prefix = trim((string) config('submission.public_media_prefix', 'products'), '/').'/';

        return str_starts_with($path, $prefix) ? '/media/'.$path : '/storage/'.ltrim($path, '/');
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
            'starting_price' => $p->starting_price,
            'affiliate_commission' => $p->affiliate_commission,
            'last_verified_at' => $p->last_verified_at?->toIso8601String(),
            'backlink_verified_at' => $p->backlink_verified_at?->toIso8601String(),
            'dofollow_enabled' => (bool) $p->dofollow_enabled,
            'votes_count' => (int) $p->votes_count,
            'views_count' => (int) ($p->views_count ?? 0),
            'outbound_clicks_count' => (int) ($p->outbound_clicks_count ?? 0),
            'ranking_score' => ((int) $p->votes_count * 10) + ((int) ($p->outbound_clicks_count ?? 0) * 3) + (int) ($p->views_count ?? 0),
            'rating_avg' => $p->rating_avg !== null ? (float) $p->rating_avg : null,
            'reviews_count' => $p->reviews_count,
            'is_featured' => $p->is_featured,
            'status_badges' => array_values(array_filter((array) ($p->status_badges ?? []))),
            'indie_tags' => array_values(array_filter((array) ($p->indie_tags ?? []))),
            'alternatives_to' => array_values(array_filter((array) ($p->alternatives_to ?? []))),
            'is_unique' => (bool) $p->is_unique,
            'last_activity_at' => $p->last_activity_at?->toIso8601String(),
            'category' => $p->categories->first()?->only(['name', 'slug']),
        ];

        if ($p->relationLoaded('tags')) {
            $card['tags'] = $p->tags->map->only(['name', 'slug'])->values()->all();
        }

        return $card;
    }
}
