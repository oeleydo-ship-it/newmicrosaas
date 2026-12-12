<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Jobs\ReindexProductVotes;
use App\Domain\Community\Models\Review;
use App\Domain\Community\Services\MergeProductReviews;
use App\Domain\Community\Services\MergeProductVotes;
use App\Domain\Community\Services\RatingCalculator;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Cache::flush());

function reviewable(array $over = []): Product
{
    return Product::factory()->published()->create($over);
}

function reviewBody(array $over = []): array
{
    return $over + ['rating' => 4, 'title' => 'Solid tool', 'body' => 'Works well for our team, setup took ten minutes.'];
}

function postReview(User $u, Product $p, array $over = [])
{
    return test()->actingAs($u)->postJson("/products/{$p->slug}/reviews", reviewBody($over));
}

function makeReview(Product $p, int $rating = 4, ?User $u = null): Review
{
    $review = Review::create(['product_id' => $p->id, 'user_id' => ($u ?? User::factory()->create())->id, 'rating' => $rating, 'body' => 'Some thoughtful review text.']);
    app(\App\Domain\Community\Actions\RecalculateProductRating::class)->handle($p->id);

    return $review;
}

it('creates a review and recalculates the product aggregates', function () {
    $p = reviewable();
    postReview(User::factory()->create(), $p, ['rating' => 5])->assertCreated();
    postReview(User::factory()->create(), $p, ['rating' => 4])->assertCreated();

    $p->refresh();
    $c = RatingCalculator::globalMean();
    expect($p->reviews_count)->toBe(2)
        ->and((float) $p->rating_avg)->toBe(4.5)
        ->and((float) $p->weighted_rating)->toEqualWithDelta(RatingCalculator::bayesian(4.5, 2, $c), 0.0001);
});

it('validates the payload', function (array $bad, string $field) {
    postReview(User::factory()->create(), reviewable(), $bad)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'rating 0' => [['rating' => 0], 'rating'],
    'rating 6' => [['rating' => 6], 'rating'],
    'rating text' => [['rating' => 'five'], 'rating'],
    'short body' => [['body' => 'too short'], 'body'],
    'long title' => [['title' => str_repeat('a', 121)], 'title'],
]);

it('second review by the same user is 422 and writes nothing', function () {
    $p = reviewable();
    $u = User::factory()->create();
    postReview($u, $p)->assertCreated();
    postReview($u, $p)->assertUnprocessable()->assertJsonValidationErrors('review');

    expect(Review::where('product_id', $p->id)->count())->toBe(1);
});

it('a user who deleted their review may write a new one, and a hidden review blocks it', function () {
    $p = reviewable();
    $u = User::factory()->create();
    $first = postReview($u, $p, ['rating' => 1])->json('id');
    $this->actingAs($u)->deleteJson("/reviews/{$first}")->assertOk();
    expect($p->fresh()->reviews_count)->toBe(0)->and($p->fresh()->rating_avg)->toBeNull();

    postReview($u, $p, ['rating' => 5])->assertCreated();
    expect($p->fresh()->reviews_count)->toBe(1);

    $other = User::factory()->create();
    $r = makeReview($p, 2, $other);
    $this->actingAs(roleUser('moderator'))->postJson("/admin/reviews/{$r->id}/hide")->assertOk();
    postReview($other, $p)->assertUnprocessable();
    $this->actingAs($other)->deleteJson("/reviews/{$r->id}")->assertForbidden();
    $this->actingAs($other)->putJson("/reviews/{$r->id}", reviewBody())->assertForbidden();
});

it('unique constraint is soft-delete aware at the database level', function () {
    $p = reviewable();
    $u = User::factory()->create();
    $a = makeReview($p, 3, $u);
    expect(fn () => DB::transaction(fn () => makeReview($p, 4, $u)))->toThrow(\Illuminate\Database\UniqueConstraintViolationException::class);
    $a->delete();
    expect(makeReview($p, 4, $u)->exists)->toBeTrue();
});

it('only published, non-deleted products accept reviews', function () {
    $u = User::factory()->create();
    foreach ([Product::factory()->create(), tap(Product::factory()->published()->create(), fn ($x) => $x->delete())] as $p) {
        $this->actingAs($u)->postJson("/products/{$p->slug}/reviews", reviewBody())->assertNotFound();
    }
    expect(Review::count())->toBe(0);
});

it('owner and submitter cannot review their own product', function () {
    $owner = User::factory()->create();
    $submitter = User::factory()->create();
    $p = reviewable(['owner_id' => $owner->id, 'submitted_by' => $submitter->id]);

    postReview($owner, $p)->assertForbidden();
    postReview($submitter, $p)->assertForbidden();
    expect(Review::count())->toBe(0);
});

it('guests get 401, unverified users are redirected', function () {
    $p = reviewable();
    $this->postJson("/products/{$p->slug}/reviews", reviewBody())->assertUnauthorized();
    $this->actingAs(User::factory()->unverified()->create())->post("/products/{$p->slug}/reviews", reviewBody())->assertRedirect();
    expect(Review::count())->toBe(0);
});

it('owner cannot update or delete a review but can respond (once, editable)', function () {
    $owner = User::factory()->create();
    $p = reviewable(['owner_id' => $owner->id]);
    $r = makeReview($p, 2);

    $this->actingAs($owner)->putJson("/reviews/{$r->id}", reviewBody())->assertForbidden();
    $this->actingAs($owner)->deleteJson("/reviews/{$r->id}")->assertForbidden();

    $this->actingAs($owner)->putJson("/reviews/{$r->id}/response", ['body' => 'Sorry to hear that.'])->assertOk();
    $this->actingAs($owner)->putJson("/reviews/{$r->id}/response", ['body' => 'We fixed it in v2.'])->assertOk();
    $r->refresh();
    expect($r->owner_response)->toBe('We fixed it in v2.')->and($r->owner_responder_id)->toBe($owner->id)
        ->and($p->fresh()->reviews_count)->toBe(1);

    $this->actingAs($owner)->deleteJson("/reviews/{$r->id}/response")->assertOk();
    expect($r->fresh()->owner_response)->toBeNull();
});

it('only the verified owner may respond (not the submitter, author, other users or moderators)', function () {
    $submitter = User::factory()->create();
    $p = reviewable(['submitted_by' => $submitter->id]);
    $r = makeReview($p);

    foreach ([$submitter, $r->user, User::factory()->create(), roleUser('moderator'), roleUser('product_owner')] as $u) {
        $this->actingAs($u)->putJson("/reviews/{$r->id}/response", ['body' => 'Hello there'])->assertForbidden();
    }
    $p2 = reviewable();
    $r2 = makeReview($p2);
    $this->actingAs(User::factory()->create())->putJson("/reviews/{$r2->id}/response", ['body' => 'Hello there'])->assertForbidden();
});

it('only the author can edit or delete; others get 403', function () {
    $r = makeReview(reviewable());
    $this->actingAs(User::factory()->create())->putJson("/reviews/{$r->id}", reviewBody())->assertForbidden();
    $this->actingAs(User::factory()->create())->deleteJson("/reviews/{$r->id}")->assertForbidden();
    $this->actingAs(roleUser('admin'))->deleteJson("/reviews/{$r->id}")->assertForbidden();
});

it('editing stores a revision of the previous content and recalculates', function () {
    $p = reviewable();
    $u = User::factory()->create();
    $id = postReview($u, $p, ['rating' => 2, 'body' => 'Original text of the review.'])->json('id');

    $this->actingAs($u)->putJson("/reviews/{$id}", reviewBody(['rating' => 5, 'body' => 'Edited text of the review.']))->assertOk();

    $rev = DB::table('review_revisions')->where('review_id', $id)->get();
    expect($rev)->toHaveCount(1)->and($rev[0]->rating)->toBe(2)->and($rev[0]->body)->toBe('Original text of the review.');
    $r = Review::find($id);
    expect($r->rating)->toBe(5)->and($r->edited_at)->not->toBeNull()->and((float) $p->fresh()->rating_avg)->toBe(5.0);

    // an unchanged resubmit writes nothing
    $this->actingAs($u)->putJson("/reviews/{$id}", reviewBody(['rating' => 5, 'body' => 'Edited text of the review.']))->assertOk();
    expect(DB::table('review_revisions')->where('review_id', $id)->count())->toBe(1);
});

it('helpful votes are idempotent, not on own review, and count correctly', function () {
    $r = makeReview(reviewable());
    $v = User::factory()->create();

    $this->actingAs($v)->postJson("/reviews/{$r->id}/helpful")->assertOk()->assertExactJson(['voted' => true, 'count' => 1]);
    $this->actingAs($v)->postJson("/reviews/{$r->id}/helpful")->assertOk()->assertExactJson(['voted' => true, 'count' => 1]);
    $this->actingAs(User::factory()->create())->postJson("/reviews/{$r->id}/helpful")->assertJson(['count' => 2]);
    $this->actingAs($v)->deleteJson("/reviews/{$r->id}/helpful")->assertExactJson(['voted' => false, 'count' => 1]);
    $this->actingAs($v)->deleteJson("/reviews/{$r->id}/helpful")->assertExactJson(['voted' => false, 'count' => 1]);
    $this->actingAs($r->user)->postJson("/reviews/{$r->id}/helpful")->assertForbidden();

    expect(DB::table('review_votes')->where('review_id', $r->id)->count())->toBe(1);
});

it('reporting creates one review_reports row per user; own review cannot be reported', function () {
    $r = makeReview(reviewable());
    $u = User::factory()->create();

    $this->actingAs($u)->postJson("/reviews/{$r->id}/report", ['reason' => 'spam', 'details' => 'ad'])->assertCreated();
    $this->actingAs($u)->postJson("/reviews/{$r->id}/report", ['reason' => 'fake'])->assertCreated();
    expect(DB::table('review_reports')->where('review_id', $r->id)->count())->toBe(1);

    $this->actingAs($u)->postJson("/reviews/{$r->id}/report", ['reason' => 'nonsense'])->assertUnprocessable();
    $this->actingAs($r->user)->postJson("/reviews/{$r->id}/report", ['reason' => 'spam'])->assertForbidden();
});

it('moderators hide and unhide reviews with recalculation and audit; users cannot', function () {
    $p = reviewable();
    makeReview($p, 5);
    $bad = makeReview($p, 1);
    Queue::fake();
    $mod = roleUser('moderator');

    $this->actingAs(User::factory()->create())->postJson("/admin/reviews/{$bad->id}/hide")->assertForbidden();
    $this->actingAs($mod)->postJson("/admin/reviews/{$bad->id}/hide", ['reason' => 'abuse'])->assertOk();

    expect($p->fresh()->reviews_count)->toBe(1)->and((float) $p->fresh()->rating_avg)->toBe(5.0)
        ->and(AuditLog::where('action', 'review.hidden')->where('actor_id', $mod->id)->count())->toBe(1);
    Queue::assertPushed(ReindexProductVotes::class);

    $this->actingAs($mod)->postJson("/admin/reviews/{$bad->id}/unhide")->assertOk();
    expect($p->fresh()->reviews_count)->toBe(2)->and((float) $p->fresh()->rating_avg)->toBe(3.0)
        ->and(AuditLog::where('action', 'review.unhidden')->count())->toBe(1);
});

it('zero reviews: no rating stored, global mean falls back to the configured default', function () {
    $p = reviewable();
    $p->refresh();
    expect($p->rating_avg)->toBeNull()->and($p->reviews_count)->toBe(0)
        ->and(RatingCalculator::globalMean(fresh: true))->toBe(3.0);
});

it('global mean ignores hidden, deleted and unpublished-product reviews', function () {
    $p = reviewable();
    makeReview($p, 5);
    makeReview($p, 1)->delete();
    $hidden = makeReview($p, 1);
    $hidden->forceFill(['hidden_at' => now()])->save();
    makeReview(Product::factory()->create(), 1); // draft product

    expect(RatingCalculator::globalMean(fresh: true))->toBe(5.0);
});

it('recalc flushes the home feed and queues a debounced reindex', function () {
    Queue::fake();
    Cache::put(HomeFeed::KEY, ['stale' => true]);
    $p = reviewable();

    postReview(User::factory()->create(), $p)->assertCreated();

    expect(Cache::has(HomeFeed::KEY))->toBeFalse();
    Queue::assertPushed(ReindexProductVotes::class, fn ($j) => $j->productId === $p->id);
});

it('throttles review creation per user', function () {
    $u = User::factory()->create();
    foreach (range(1, 10) as $i) {
        postReview($u, reviewable())->assertCreated();
    }
    postReview($u, reviewable())->assertStatus(429);
});

it('product page lists reviews with pagination, viewer state and no hidden reviews', function () {
    $p = reviewable();
    foreach (range(1, 12) as $i) {
        makeReview($p, 4);
    }
    $hidden = makeReview($p, 1);
    $hidden->forceFill(['hidden_at' => now()])->save();
    $viewer = User::factory()->create();
    $mine = makeReview($p, 3, $viewer);

    $this->actingAs($viewer)->get("/products/{$p->slug}")->assertInertia(fn (Assert $page) => $page
        ->component('Products/Show')
        ->has('reviews.data', 10)
        ->where('reviews.total', 13)
        ->where('my_review.id', $mine->id)
        ->where('review_viewer.can_review', false)
        ->where('review_viewer.blocked', 'has_review'));

    $this->get("/products/{$p->slug}?reviews_page=2")->assertInertia(fn (Assert $page) => $page
        ->has('reviews.data', 3)->where('reviews.current_page', 2));
});

it('exposes review_viewer.can_review for eligible users and the owner flag', function () {
    $owner = User::factory()->create();
    $p = reviewable(['owner_id' => $owner->id]);

    $this->actingAs(User::factory()->create())->get("/products/{$p->slug}")->assertInertia(fn (Assert $a) => $a->where('review_viewer.can_review', true)->where('review_viewer.is_owner', false));
    $this->actingAs($owner)->get("/products/{$p->slug}")->assertInertia(fn (Assert $a) => $a->where('review_viewer.can_review', false)->where('review_viewer.blocked', 'owner')->where('review_viewer.is_owner', true));
});

it('emits no AggregateRating when there are no reviews and correct values otherwise [RF 5]', function () {
    $p = reviewable();
    $this->get("/products/{$p->slug}")->assertInertia(fn (Assert $a) => $a
        ->where('structured_data.@type', 'Product')->missing('structured_data.aggregateRating'));

    makeReview($p, 5);
    makeReview($p, 4);
    app(\App\Domain\Community\Actions\RecalculateProductRating::class)->handle($p->id);

    $this->get("/products/{$p->slug}")->assertInertia(fn (Assert $a) => $a
        ->where('structured_data.aggregateRating.ratingValue', 4.5)
        ->where('structured_data.aggregateRating.reviewCount', 2)
        ->where('structured_data.aggregateRating.bestRating', 5));

    // all reviews hidden -> omitted again
    Review::query()->update(['hidden_at' => now()]);
    app(\App\Domain\Community\Actions\RecalculateProductRating::class)->handle($p->id);
    $this->get("/products/{$p->slug}")->assertInertia(fn (Assert $a) => $a->missing('structured_data.aggregateRating'));
});

it('merge keeps the newest review of a user who reviewed both products and recalculates the target', function () {
    MergeProducts::flushRegistered();
    MergeProductReviews::register();
    $keep = reviewable(['slug' => 'keep-it']);
    $drop = reviewable(['slug' => 'drop-it']);
    $both = User::factory()->create();
    $onlyDrop = User::factory()->create();
    $oldKeep = makeReview($keep, 1, $both);
    $oldKeep->forceFill(['created_at' => now()->subDays(3)])->save();
    $newDrop = makeReview($drop, 5, $both);
    $solo = makeReview($drop, 3, $onlyDrop);
    app(\App\Domain\Community\Actions\RecalculateProductRating::class)->handle($keep->id);

    app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop);

    $live = Review::where('product_id', $keep->id)->orderBy('id')->get();
    expect($live->pluck('id')->all())->toBe([$newDrop->id, $solo->id])
        ->and(Review::withTrashed()->find($oldKeep->id)->trashed())->toBeTrue();
    $keep->refresh();
    expect($keep->reviews_count)->toBe(2)->and((float) $keep->rating_avg)->toBe(4.0);
    MergeProducts::flushRegistered();
    MergeProductVotes::register();
});

it('the nightly command re-applies the global mean and repairs drifted aggregates', function () {
    $a = reviewable();
    $b = reviewable();
    makeReview($a, 5);
    makeReview($b, 1);
    DB::table('products')->where('id', $a->id)->update(['reviews_count' => 99, 'weighted_rating' => 1]);

    $this->artisan('community:recalc-ratings')->assertSuccessful();

    $a->refresh();
    expect($a->reviews_count)->toBe(1)
        ->and((float) $a->weighted_rating)->toEqualWithDelta(RatingCalculator::bayesian(5.0, 1, 3.0), 0.0001);
});
