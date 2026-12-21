<?php

use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Actions\ReconcileVoteCounts;
use App\Domain\Community\Actions\ToggleProductVote;
use App\Domain\Community\Jobs\ReindexProductVotes;
use App\Domain\Community\Models\AbuseFlag;
use App\Domain\Community\Services\MergeProductVotes;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function votable(): Product
{
    return Product::factory()->published()->create();
}

function voteUrl(Product $p): string
{
    return '/products/'.$p->slug.'/vote';
}

it('POST sets the vote idempotently and returns {voted, count}', function () {
    $user = User::factory()->create();
    $p = votable();

    $this->actingAs($user)->postJson(voteUrl($p))->assertOk()->assertExactJson(['voted' => true, 'count' => 1]);
    $this->actingAs($user)->postJson(voteUrl($p))->assertOk()->assertExactJson(['voted' => true, 'count' => 1]);

    expect(DB::table('product_votes')->where('product_id', $p->id)->count())->toBe(1)
        ->and($p->fresh()->votes_count)->toBe(1);
});

it('DELETE removes the vote idempotently and removing then re-adding works', function () {
    $user = User::factory()->create();
    $p = votable();

    $this->actingAs($user)->postJson(voteUrl($p))->assertJson(['voted' => true, 'count' => 1]);
    $this->actingAs($user)->deleteJson(voteUrl($p))->assertOk()->assertExactJson(['voted' => false, 'count' => 0]);
    $this->actingAs($user)->deleteJson(voteUrl($p))->assertOk()->assertExactJson(['voted' => false, 'count' => 0]);
    $this->actingAs($user)->postJson(voteUrl($p))->assertOk()->assertExactJson(['voted' => true, 'count' => 1]);

    expect($p->fresh()->votes_count)->toBe(1);
});

it('counts votes from several users and never goes below zero', function () {
    $p = votable();
    User::factory()->count(3)->create()->each(fn ($u) => $this->actingAs($u)->postJson(voteUrl($p)));
    expect($p->fresh()->votes_count)->toBe(3);

    $p->forceFill(['votes_count' => 0])->save(); // corrupted counter
    $voter = DB::table('product_votes')->first();
    $this->actingAs(User::find($voter->user_id))->deleteJson(voteUrl($p))->assertJson(['count' => 0]);
    expect($p->fresh()->votes_count)->toBe(0);
});

it('guests get 401 for JSON and a login redirect otherwise, and nothing is written', function () {
    $p = votable();

    $this->postJson(voteUrl($p))->assertUnauthorized();
    $this->deleteJson(voteUrl($p))->assertUnauthorized();
    $this->post(voteUrl($p))->assertRedirect('/login');

    expect(DB::table('product_votes')->count())->toBe(0);
});

it('only published products are votable', function () {
    $user = User::factory()->create();
    foreach ([ProductStatus::Draft, ProductStatus::Suspended] as $status) {
        $p = Product::factory()->status($status)->create();
        $this->actingAs($user)->postJson(voteUrl($p))->assertNotFound();
        $this->actingAs($user)->deleteJson(voteUrl($p))->assertNotFound();
    }
    $trashed = votable();
    $trashed->delete();
    $this->actingAs($user)->postJson(voteUrl($trashed))->assertNotFound();
    $this->actingAs($user)->postJson('/products/does-not-exist/vote')->assertNotFound();

    expect(DB::table('product_votes')->count())->toBe(0);
});

it('the action only adjusts the counter when a row actually changed', function () {
    $user = User::factory()->create();
    $p = votable();
    $action = app(ToggleProductVote::class);

    expect($action->handle($user, $p, true)->changed)->toBeTrue()
        ->and($action->handle($user, $p, true)->changed)->toBeFalse()
        ->and($action->handle($user, $p, false)->changed)->toBeTrue()
        ->and($action->handle($user, $p, false)->changed)->toBeFalse()
        ->and($p->fresh()->votes_count)->toBe(0);
});

it('20 parallel requests from one user create exactly one row, count 1, and no 500 [RF 4]', function () {
    // Real processes need committed data, so leave the RefreshDatabase transaction and clean up by hand.
    DB::commit();
    $user = User::factory()->create();
    $p = votable();

    try {
        $procs = [];
        for ($i = 0; $i < 20; $i++) {
            $cmd = [PHP_BINARY, base_path('tests/Support/vote_request.php'), (string) $user->id, $p->slug, 'POST', '10.0.0.'.($i + 1)];
            $procs[] = [proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), ['DB_DATABASE' => DB::getDatabaseName()] + getenv()), $pipes];
        }

        $results = [];
        foreach ($procs as [$proc, $pipes]) {
            $results[] = trim(stream_get_contents($pipes[1])).'|'.trim(stream_get_contents($pipes[2]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
        }

        foreach ($results as $r) {
            expect($r)->toStartWith('200:{"voted":true,"count":1}');
        }
        expect(DB::table('product_votes')->where('product_id', $p->id)->count())->toBe(1)
            ->and($p->fresh()->votes_count)->toBe(1);
    } finally {
        DB::table('product_votes')->where('product_id', $p->id)->delete();
        DB::table('abuse_flags')->where('user_id', $user->id)->delete();
        $p->forceDelete();
        $user->forceDelete();
    }
});

it('a burst of more than N votes per minute flags the account but does not block it', function () {
    config(['community.vote_burst.threshold' => 5, 'community.vote_burst.window_seconds' => 60]);
    $user = User::factory()->create();
    $products = Product::factory()->published()->count(7)->create();

    foreach ($products as $p) {
        $this->actingAs($user)->postJson(voteUrl($p))->assertOk(); // never blocked
    }

    $flags = AbuseFlag::where('user_id', $user->id)->get();
    expect($flags)->toHaveCount(1)
        ->and($flags[0]->kind)->toBe('vote_burst')
        ->and($flags[0]->details['votes_in_window'])->toBe(6)
        ->and($flags[0]->details['threshold'])->toBe(5)
        ->and(DB::table('product_votes')->where('user_id', $user->id)->count())->toBe(7);
});

it('exactly N votes in the window does not flag', function () {
    config(['community.vote_burst.threshold' => 5]);
    $user = User::factory()->create();
    foreach (Product::factory()->published()->count(5)->create() as $p) {
        $this->actingAs($user)->postJson(voteUrl($p))->assertOk();
    }
    expect(AbuseFlag::count())->toBe(0);
});

it('votes spread over time do not flag', function () {
    config(['community.vote_burst.threshold' => 3, 'community.vote_burst.window_seconds' => 60]);
    $user = User::factory()->create();
    foreach (Product::factory()->published()->count(6)->create() as $p) {
        $this->actingAs($user)->postJson(voteUrl($p))->assertOk();
        $this->travel(61)->seconds();
    }
    expect(AbuseFlag::count())->toBe(0);
});

it('a shared IP alone does not flag anyone', function () {
    config(['community.vote_burst.threshold' => 3]);
    $products = Product::factory()->published()->count(3)->create();

    foreach (User::factory()->count(8)->create() as $user) {
        foreach ($products as $p) {
            $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson(voteUrl($p))->assertOk();
        }
    }
    expect(AbuseFlag::count())->toBe(0);
});

it('does not stack duplicate flags for one burst but flags again after the cooldown', function () {
    config(['community.vote_burst.threshold' => 2, 'community.vote_burst.window_seconds' => 60, 'community.vote_burst.flag_cooldown_seconds' => 3600]);
    $user = User::factory()->create();
    foreach (Product::factory()->published()->count(6)->create() as $p) {
        $this->actingAs($user)->postJson(voteUrl($p))->assertOk();
    }
    expect(AbuseFlag::count())->toBe(1);

    $this->travel(2)->hours();
    foreach (Product::factory()->published()->count(4)->create() as $p) {
        $this->actingAs($user)->postJson(voteUrl($p))->assertOk();
    }
    expect(AbuseFlag::count())->toBe(2);
});

it('the vote route is rate limited per user', function () {
    $user = User::factory()->create();
    $p = votable();
    for ($i = 0; $i < 60; $i++) {
        $this->actingAs($user)->postJson(voteUrl($p))->assertOk();
    }
    $this->actingAs($user)->postJson(voteUrl($p))->assertStatus(429);
});

it('merging products moves votes, dedupes on user, and recomputes the count', function () {
    MergeProductVotes::register();
    $keep = votable();
    $drop = votable();
    [$a, $b, $c] = User::factory()->count(3)->create();
    foreach ([[$a, $keep], [$b, $keep], [$b, $drop], [$c, $drop]] as [$u, $p]) {
        app(ToggleProductVote::class)->handle($u, $p, true);
    }
    expect($keep->fresh()->votes_count)->toBe(2)->and($drop->fresh()->votes_count)->toBe(2);

    app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop);

    expect(DB::table('product_votes')->where('product_id', $keep->id)->pluck('user_id')->sort()->values()->all())->toBe([$a->id, $b->id, $c->id])
        ->and(DB::table('product_votes')->where('product_id', $drop->id)->count())->toBe(0)
        ->and($keep->fresh()->votes_count)->toBe(3)
        ->and(Product::withTrashed()->find($drop->id)->votes_count)->toBe(0);
});

it('reconcile recomputes votes_count from product_votes and reports drift', function () {
    $p = votable();
    $q = votable();
    $zero = votable();
    foreach (User::factory()->count(3)->create() as $u) {
        app(ToggleProductVote::class)->handle($u, $p, true);
    }
    app(ToggleProductVote::class)->handle(User::factory()->create(), $q, true);
    $p->forceFill(['votes_count' => 99])->save();
    $zero->forceFill(['votes_count' => 7])->save();

    $fixed = app(ReconcileVoteCounts::class)->handle();

    expect($fixed)->toBe(2)
        ->and($p->fresh()->votes_count)->toBe(3)
        ->and($q->fresh()->votes_count)->toBe(1)
        ->and($zero->fresh()->votes_count)->toBe(0);
    expect(app(ReconcileVoteCounts::class)->handle())->toBe(0);
});

it('the reconcile command runs the action and is scheduled nightly', function () {
    $p = votable();
    $p->forceFill(['votes_count' => 5])->save();

    $this->artisan('community:reconcile-votes')->expectsOutputToContain('1')->assertSuccessful();
    expect($p->fresh()->votes_count)->toBe(0);

    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'community:reconcile-votes'));
    expect($event)->not->toBeNull()->and($event->expression)->toBe('30 3 * * *');
});

it('product pages expose the viewer vote state', function () {
    $user = User::factory()->create();
    $voted = votable();
    $other = votable();
    app(ToggleProductVote::class)->handle($user, $voted, true);

    $this->actingAs($user)->get('/products/'.$voted->slug)
        ->assertInertia(fn (Assert $page) => $page->where('product.viewer_voted', true));
    $this->actingAs($user)->get('/products/'.$other->slug)
        ->assertInertia(fn (Assert $page) => $page->where('product.viewer_voted', false));
    $this->app['auth']->forgetGuards();
    $this->get('/products/'.$voted->slug)
        ->assertInertia(fn (Assert $page) => $page->where('product.viewer_voted', false));
    $this->actingAs($user);

    $this->actingAs($user)->get('/products')
        ->assertInertia(fn (Assert $page) => $page->where('products.data', fn ($rows) => collect($rows)->firstWhere('id', $voted->id)['viewer_voted'] === true
            && collect($rows)->firstWhere('id', $other->id)['viewer_voted'] === false));
    $this->actingAs($user)->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('feed.recent', fn ($rows) => collect($rows)->firstWhere('id', $voted->id)['viewer_voted'] === true));
});

it('a burst of votes queues ONE debounced reindex per product, after commit, never inline', function () {
    Queue::fake();
    $p = votable();
    $other = votable();

    foreach (User::factory()->count(5)->create() as $u) {
        $this->actingAs($u)->postJson(voteUrl($p))->assertOk();
    }
    $this->actingAs(User::factory()->create())->postJson(voteUrl($other))->assertOk();

    Queue::assertPushed(ReindexProductVotes::class, 2);
    Queue::assertPushed(ReindexProductVotes::class, fn ($j) => $j->productId === $p->id && $j->delay !== null && $j->afterCommit === true);
});

it('no-op votes do not queue a reindex', function () {
    $user = User::factory()->create();
    $p = votable();
    app(ToggleProductVote::class)->handle($user, $p, true);
    Queue::fake();

    app(ToggleProductVote::class)->handle($user, $p, true);
    app(ToggleProductVote::class)->handle(User::factory()->create(), votable(), false);

    Queue::assertNothingPushed();
});

it('the reindex job pushes the product with its current vote count to the search index', function () {
    \Tests\Support\SpyEngine::reset();
    app(\Laravel\Scout\EngineManager::class)->extend('spy', fn () => new \Tests\Support\SpyEngine);
    config(['scout.driver' => 'spy']);
    $p = votable();
    app(ToggleProductVote::class)->handle(User::factory()->create(), $p, true);
    $draft = Product::factory()->status(ProductStatus::Draft)->create();
    \Tests\Support\SpyEngine::reset();

    (new ReindexProductVotes($p->id))->handle();
    (new ReindexProductVotes($draft->id))->handle();

    expect(\Tests\Support\SpyEngine::$calls)->toBe(['update:'.$p->id]);
});

it('reconcile queues a reindex only for the products it corrected', function () {
    $fixed = votable();
    $fine = votable();
    app(ToggleProductVote::class)->handle(User::factory()->create(), $fine, true);
    $fixed->forceFill(['votes_count' => 9])->save();
    Queue::fake();

    expect(app(ReconcileVoteCounts::class)->handle())->toBe(1);

    Queue::assertPushed(ReindexProductVotes::class, 1);
    Queue::assertPushed(ReindexProductVotes::class, fn ($j) => $j->productId === $fixed->id);
});

it('pages show the live vote count even when the cached home feed is stale', function () {
    $p = votable();
    $this->get('/')->assertOk(); // warms the cached feed with votes_count 0
    app(ToggleProductVote::class)->handle(User::factory()->create(), $p, true);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('feed.recent', fn ($rows) => collect($rows)->firstWhere('id', $p->id)['votes_count'] === 1));
});
