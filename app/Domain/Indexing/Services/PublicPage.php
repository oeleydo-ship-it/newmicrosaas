<?php

namespace App\Domain\Indexing\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Support\ForumSeo;
use Illuminate\Database\Eloquent\Model;

/** What a search engine may know about a blog post, product or forum thread: its address and whether it belongs in an index. */
final class PublicPage
{
    /** @var array<string, class-string<Model>> */
    public const TYPES = ['blog' => BlogPost::class, 'products' => Product::class, 'forum' => ForumPost::class];

    private const PATHS = ['blog' => '/blog/', 'products' => '/products/', 'forum' => '/forum/'];

    /** A change to one of these is worth another visit. Votes, views, scores, pins and activity dates are not. */
    private const CONTENT = [
        'blog' => ['title', 'excerpt', 'content', 'cover_image_url', 'meta_title', 'meta_description', 'faq_schema'],
        'products' => ['name', 'tagline', 'description', 'website_url', 'logo_path', 'pricing_model', 'starting_price', 'product_type'],
        'forum' => ['title', 'body', 'link_url', 'image_url', 'video_url'],
    ];

    /** These decide whether, and where, the page is public. */
    private const VISIBILITY = [
        'blog' => ['slug', 'status', 'noindex', 'canonical_url'],
        'products' => ['slug', 'status'],
        'forum' => ['slug', 'hidden_at'],
    ];

    public static function type(Model $model): string
    {
        return array_search($model::class, self::TYPES, true) ?: throw new \InvalidArgumentException($model::class.' has no public page.');
    }

    public static function url(Model $model): string
    {
        return IndexingSettings::absolute(self::PATHS[self::type($model)].$model->slug);
    }

    /** @return list<string> */
    public static function contentAttributes(Model $model): array
    {
        return self::CONTENT[self::type($model)];
    }

    /** @return list<string> */
    public static function lastModifiedAttributes(Model $model): array
    {
        return [...self::CONTENT[self::type($model)], ...self::VISIBILITY[self::type($model)]];
    }

    public static function isIndexable(Model $model): bool
    {
        if ($model->deleted_at !== null || blank($model->slug)) {
            return false;
        }

        return match (true) {
            $model instanceof BlogPost => $model->status === 'published' && ! $model->noindex
                && (blank($model->canonical_url) || rtrim((string) $model->canonical_url, '/') === self::url($model)),
            $model instanceof Product => $model->status === ProductStatus::Published,
            $model instanceof ForumPost => $model->hidden_at === null && ! ForumSeo::isThinPost($model),
            default => false,
        };
    }

    /** The page behind an address of this site, if it is one that may be announced. */
    public static function find(string $url): ?Model
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (strcasecmp((string) parse_url($url, PHP_URL_HOST), IndexingSettings::host()) !== 0) {
            return null;
        }
        foreach (self::PATHS as $type => $prefix) {
            if (str_starts_with($path, $prefix)) {
                $model = self::TYPES[$type]::query()->where('slug', substr(rtrim($path, '/'), strlen($prefix)))->first();

                return $model !== null && self::isIndexable($model) ? $model : null;
            }
        }

        return null;
    }
}
