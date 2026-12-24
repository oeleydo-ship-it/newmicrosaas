<?php

namespace App\Support\Seo;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;

/**
 * Standardized SEO & OpenGraph metadata payload shared with Inertia pages.
 */
final class SeoData
{
    /** @return array<string, mixed> */
    public static function forProduct(Product $product, string $canonical): array
    {
        // The bare name says little in search results: add the tagline, or what the page holds.
        $category = $product->categories->first()?->name;
        $contents = $category ? "{$category} software: pricing, features and reviews" : 'Pricing, features and reviews';
        $title = PageTitle::describe($product->name, trim((string) $product->tagline) ?: $contents);
        $title = PageTitle::extend($title, $contents);
        $description = trim((string) ($product->tagline ?: mb_strimwidth((string) ($product->description ?? ''), 0, 160, '…')));
        if ($description === '') {
            $description = "Discover {$product->name} on AI SaaS Directory.";
        }

        $logo = ProductCardPresenter::logoUrl($product->logo_path);
        $image = $logo ? url($logo) : null;

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'noindex' => false,
            'robots' => 'index,follow',
            'og' => array_filter([
                'title' => $title,
                'description' => $description,
                'url' => $canonical,
                'type' => 'website',
                'image' => $image,
            ], fn ($v) => $v !== null),
        ];
    }

    /** @return array<string, mixed> */
    public static function forDirectory(string $title, string $description, string $baseCanonical, bool $noindex): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $baseCanonical,
            'noindex' => $noindex,
            'robots' => $noindex ? 'noindex,follow' : 'index,follow',
            'og' => [
                'title' => $title,
                'description' => $description,
                'url' => $baseCanonical,
                'type' => 'website',
            ],
        ];
    }
}
