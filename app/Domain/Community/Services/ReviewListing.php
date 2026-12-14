<?php

namespace App\Domain\Community\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\Review;
use App\Domain\Identity\Services\PublicIdentity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Builds the reviews props of the product page (paginated list, the viewer's own review, summary, abilities). */
class ReviewListing
{
    public const PAGE_NAME = 'reviews_page';

    /** @return array<string, mixed> */
    public static function props(Product $product, ?User $viewer): array
    {
        $paginator = Review::query()->visible()->where('product_id', $product->id)
            ->with(['user.profile'])
            ->orderByDesc('helpful_count')->orderByDesc('id')
            ->paginate((int) config('community.reviews.per_page', 10), ['*'], self::PAGE_NAME)
            ->fragment('reviews');

        $helpful = $viewer ? DB::table('review_votes')->where('user_id', $viewer->id)->whereIn('review_id', $paginator->pluck('id'))->pluck('review_id')->flip() : collect();
        $paginator->through(function (Review $r) use ($product, $viewer, $helpful) {
            $r->setRelation('product', $product);

            return self::present($r, $viewer, isset($helpful[$r->id]));
        });

        $mine = $viewer ? Review::query()->where('product_id', $product->id)->where('user_id', $viewer->id)->with('user.profile')->first() : null;
        if ($mine) {
            $mine->setRelation('product', $product);
        }

        $counts = DB::table('reviews')->where('product_id', $product->id)->whereNull('deleted_at')->whereNull('hidden_at')
            ->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating');

        $blocked = null;
        if ($viewer) {
            $blocked = match (true) {
                $viewer->id === $product->owner_id => 'owner',
                $viewer->id === $product->submitted_by => 'submitter',
                $mine !== null => 'has_review',
                default => null,
            };
        }

        return [
            'reviews' => $paginator,
            'my_review' => $mine ? self::present($mine, $viewer, false) + ['hidden' => $mine->isHidden()] : null,
            'review_summary' => [
                'average' => $product->rating_avg !== null ? (float) $product->rating_avg : null,
                'count' => (int) $product->reviews_count,
                'distribution' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
            ],
            'review_viewer' => [
                'can_review' => $viewer !== null && $blocked === null,
                'blocked' => $blocked,
                'is_owner' => $viewer !== null && $product->owner_id !== null && $viewer->id === $product->owner_id,
                'min_body' => (int) config('community.reviews.body_min'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function present(Review $r, ?User $viewer, bool $viewerHelpful): array
    {
        return [
            'id' => $r->id,
            'rating' => $r->rating,
            'title' => $r->title,
            'body' => $r->body,
            'helpful_count' => $r->helpful_count,
            'created_at' => $r->created_at?->toIso8601String(),
            'edited_at' => $r->edited_at?->toIso8601String(),
            // One public name everywhere (PublicIdentity); never users.name. Anonymised reviews read "Deleted user".
            'author' => PublicIdentity::name($r->user),
            'author_username' => PublicIdentity::username($r->user),
            'mine' => $viewer !== null && $viewer->id === $r->user_id,
            'viewer_helpful' => $viewerHelpful,
            'owner_response' => $r->owner_response !== null ? ['body' => $r->owner_response, 'responded_at' => $r->owner_responded_at?->toIso8601String()] : null,
            'can' => [
                'vote' => $viewer !== null && $viewer->can('vote', $r),
                'report' => $viewer !== null && $viewer->can('report', $r),
                'respond' => $viewer !== null && $viewer->can('respond', $r),
                'hide' => $viewer !== null && $viewer->can('hide', $r),
            ],
        ];
    }

    /** schema.org Product node; AggregateRating only when there is at least one visible rating. */
    public static function structuredData(Product $product, string $url): array
    {
        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'description' => $product->tagline,
            'url' => $url,
        ], fn ($v) => $v !== null && $v !== '');

        if ((int) $product->reviews_count > 0 && $product->rating_avg !== null) {
            $data['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => (float) $product->rating_avg,
                'reviewCount' => (int) $product->reviews_count,
                'bestRating' => 5,
                'worstRating' => 1,
            ];
        }

        return $data;
    }
}
