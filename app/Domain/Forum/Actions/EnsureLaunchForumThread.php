<?php

namespace App\Domain\Forum\Actions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Domain\Forum\Models\ForumVote;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Idempotently creates and links a Community Forum launch thread when a product is approved/published.
 */
final class EnsureLaunchForumThread
{
    public function handle(Product $product, ?User $fallbackAuthor = null): ?ForumPost
    {
        if ($product->forum_thread_id !== null) {
            return ForumPost::query()->find($product->forum_thread_id);
        }

        // Reuse any existing forum post already pointing at this product.
        $existing = ForumPost::query()->where('product_id', $product->id)->first();
        if ($existing !== null) {
            $product->forceFill([
                'forum_thread_id' => $existing->id,
                'last_activity_at' => $product->last_activity_at ?? now(),
            ])->saveQuietly();

            return $existing;
        }

        $authorId = $product->owner_id ?? $product->submitted_by ?? $fallbackAuthor?->id;
        if ($authorId === null) {
            return null;
        }

        $topic = ForumTopic::query()->firstOrCreate(
            ['slug' => 'product-launches'],
            [
                'name' => 'Product Launches',
                'description' => 'Official discussion threads automatically created when products launch on the directory.',
                'sort_order' => 0,
            ]
        );

        $tagline = trim((string) ($product->tagline ?? ''));
        $title = Str::limit(
            $tagline !== '' ? "Discuss {$product->name} — {$tagline}" : "Discuss {$product->name}",
            180,
            ''
        );
        $slug = Str::limit(Str::slug("discuss-{$product->name}") ?: 'launch', 170, '').'-'.Str::lower(Str::random(6));

        $body = trim((string) ($product->description ?: $tagline ?: "Welcome to the official launch discussion for {$product->name}!"));

        $post = ForumPost::query()->create([
            'topic_id' => $topic->id,
            'user_id' => $authorId,
            'product_id' => $product->id,
            'title' => $title,
            'slug' => $slug,
            'body' => $body,
            'link_url' => url("/products/{$product->slug}"),
            'status_badges' => $product->status_badges ?? [],
            'score' => 1,
        ]);

        ForumVote::query()->firstOrCreate(
            ['post_id' => $post->id, 'user_id' => $authorId],
            ['value' => 1]
        );

        $product->forceFill([
            'forum_thread_id' => $post->id,
            'last_activity_at' => $product->last_activity_at ?? now(),
        ])->saveQuietly();

        Cache::forget('forum:topics:v1');
        foreach (['hot', 'new', 'top'] as $s) {
            Cache::forget('forum:feed:v2:all:'.$s);
            Cache::forget('forum:feed:v2:product-launches:'.$s);
        }

        return $post;
    }
}
