<?php

namespace App\Support\Seo;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;

/**
 * JSON-LD structured data builders.
 * `aggregateRating` is NEVER emitted when reviews_count == 0 (Review Focus #5).
 */
final class StructuredData
{
    /** @return array<string, mixed> */
    public static function product(Product $product, string $canonical): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => $product->name,
            'url' => $canonical,
            'applicationCategory' => $product->categories->first()?->name ?? 'BusinessApplication',
        ];

        $description = trim((string) ($product->tagline ?: $product->description ?: ''));
        if ($description !== '') {
            $data['description'] = mb_strimwidth($description, 0, 300, '…');
        }

        if ($logo = ProductCardPresenter::logoUrl($product->logo_path)) {
            $data['image'] = url($logo);
        }

        if ($product->reviews_count > 0 && $product->rating_avg !== null) {
            $data['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $product->rating_avg, 2),
                'reviewCount' => (int) $product->reviews_count,
                'bestRating' => 5,
                'worstRating' => 1,
            ];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function website(string $url): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => config('app.name', 'AI SaaS Directory'),
            'url' => $url,
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => rtrim($url, '/').'/search?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }
}
