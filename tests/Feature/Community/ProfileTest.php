<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\Review;
use App\Domain\Identity\Actions\DeleteUserAccount;
use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function profiled(array $profile = [], array $user = []): User
{
    $u = User::factory()->create($user + ['name' => 'Real Person Name']);
    app(ProvisionNewUser::class)->profileFor($u);
    $u->profile->forceFill($profile + ['username' => 'jane_doe', 'display_name' => 'Jane D', 'bio' => 'Builds things.', 'website' => 'https://jane.example'])->save();

    return $u->fresh();
}

function writeReview(User $author, Product $p, int $rating = 4): Review
{
    $review = Review::create(['product_id' => $p->id, 'user_id' => $author->id, 'rating' => $rating, 'title' => 'Nice', 'body' => 'A thoughtful review body text.']);
    app(\App\Domain\Community\Actions\RecalculateProductRating::class)->handle($p->id);

    return $review;
}

it('shows the public fields of a public profile to guests, never the email or real name', function () {
    $u = profiled();
    $p = Product::factory()->published()->create();
    writeReview($u, $p);

    $this->get('/u/jane_doe')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Users/Show')
        ->where('profile.name', 'Jane D')
        ->where('profile.username', 'jane_doe')
        ->where('profile.bio', 'Builds things.')
        ->where('profile.website', 'https://jane.example')
        ->where('profile.email', null)
        ->where('profile.is_private', false)
        ->has('reviews.data', 1)
        ->has('profile.joined_at'));
    expect($this->get('/u/jane_doe')->getContent())->not->toContain('Real Person Name');
});

it('a private profile hides bio, website and reviews from guests and other users', function () {
    $u = profiled(['is_public' => false]);
    writeReview($u, Product::factory()->published()->create());

    $check = fn (Assert $page) => $page->component('Users/Show')
        ->where('profile.name', 'Jane D')->where('profile.is_private', true)->where('profile.details_visible', false)
        ->where('profile.bio', null)->where('profile.website', null)->where('profile.email', null)->where('reviews', null)->where('profile.reviews_count', 0);

    $this->get('/u/jane_doe')->assertOk()->assertInertia($check);
    $this->actingAs(User::factory()->create())->get('/u/jane_doe')->assertOk()->assertInertia($check);
    expect($this->get('/u/jane_doe')->getContent())->not->toContain('Builds things.')->not->toContain('jane.example');
});

it('the owner and admins see everything on a private profile, including the email', function () {
    $u = profiled(['is_public' => false]);
    writeReview($u, Product::factory()->published()->create());

    foreach ([$u, roleUser('admin'), roleUser('super_admin')] as $viewer) {
        $this->actingAs($viewer)->get('/u/jane_doe')->assertInertia(fn (Assert $page) => $page
            ->where('profile.bio', 'Builds things.')->where('profile.email', $u->email)->has('reviews.data', 1));
    }
    // A moderator is not an admin for this purpose.
    $this->actingAs(roleUser('moderator'))->get('/u/jane_doe')->assertInertia(fn (Assert $page) => $page->where('profile.email', null)->where('profile.bio', null));
});

it('public profiles list only visible reviews of published products and never expose a javascript: website', function () {
    $u = profiled(['website' => 'javascript:alert(1)']);
    $live = Product::factory()->published()->create();
    $draft = Product::factory()->create();
    $hidden = Product::factory()->published()->create();
    writeReview($u, $live);
    writeReview($u, $draft);
    $h = writeReview($u, $hidden);
    $h->forceFill(['hidden_at' => now()])->save();

    $this->get('/u/jane_doe')->assertInertia(fn (Assert $page) => $page->has('reviews.data', 1)->where('profile.website', null)->where('profile.reviews_count', 1));
});

it('unknown usernames are 404 and lookup is case-insensitive', function () {
    profiled();
    $this->get('/u/nobody_here')->assertNotFound();
    $this->get('/u/JANE_DOE')->assertOk();
});

it('reviews show the one public name and never the account name; the fallback no longer leaks it', function () {
    $named = profiled(['username' => 'named_user', 'display_name' => 'Named Display'], ['name' => 'Secret Legal Name']);
    $plain = profiled(['username' => 'plain_user', 'display_name' => null], ['name' => 'Another Legal Name']);
    $noProfile = User::factory()->create(['name' => 'No Profile Legal']);
    $p = Product::factory()->published()->create();
    foreach ([$named, $plain, $noProfile] as $u) {
        writeReview($u, $p);
    }

    $response = $this->get('/products/'.$p->slug);
    $response->assertInertia(fn (Assert $page) => $page->where('reviews.data', fn ($rows) => collect($rows)->pluck('author')->sort()->values()->all() === ['Member', 'Named Display', 'plain_user']));
    expect($response->getContent())->not->toContain('Secret Legal Name')->not->toContain('Another Legal Name')->not->toContain('No Profile Legal');
});

it('users edit their public profile in settings; the username is validated and unique', function () {
    $u = profiled();
    $other = profiled(['username' => 'taken_name']);
    $valid = ['username' => 'New_Name_1', 'display_name' => 'Jay', 'bio' => 'Hi', 'website' => 'https://jay.example', 'is_public' => false];

    $this->actingAs($u)->put('/dashboard/settings/profile', $valid)->assertSessionHasNoErrors();
    expect($u->profile->fresh()->only(['username', 'display_name', 'website', 'is_public']))->toBe(['username' => 'new_name_1', 'display_name' => 'Jay', 'website' => 'https://jay.example', 'is_public' => false]);

    foreach ([['username' => 'taken_name'], ['username' => 'ab'], ['username' => 'has space'], ['username' => 'UPPER!'], ['username' => str_repeat('a', 31)], ['website' => 'javascript:alert(1)'], ['website' => 'not a url'], ['bio' => str_repeat('x', 501)]] as $bad) {
        $this->actingAs($u)->put('/dashboard/settings/profile', $bad + $valid)->assertSessionHasErrors(array_keys($bad));
    }
    // Keeping one's own username is fine.
    $this->actingAs($u)->put('/dashboard/settings/profile', ['username' => 'new_name_1'] + $valid)->assertSessionHasNoErrors();
    expect($other->profile->fresh()->username)->toBe('taken_name');
});

it('older accounts without a profile get one with a generated username when they open settings', function () {
    $u = User::factory()->create(['name' => 'Old Timer']);
    expect($u->profile)->toBeNull();

    $this->actingAs($u)->get('/dashboard/settings')->assertOk();
    expect($u->fresh()->profile->username)->toStartWith('old_timer_');
});

it('the settings page and /profile are the same page', function () {
    $u = profiled();
    $this->actingAs($u)->get('/profile')->assertInertia(fn (Assert $page) => $page->component('Dashboard/Settings')->where('profile.username', 'jane_doe'));
    $this->actingAs($u)->get('/dashboard/settings')->assertInertia(fn (Assert $page) => $page->component('Dashboard/Settings'));
});

// ---------------------------------------------------------------------------------------------- account deletion

it('deleting an account anonymises reviews and keeps rating, text and aggregates', function () {
    $u = profiled();
    $other = User::factory()->create();
    $p = Product::factory()->published()->create();
    $mine = writeReview($u, $p, 5);
    writeReview($other, $p, 3);
    $mine->forceFill(['owner_response' => 'Thanks!'])->save();
    $before = $p->fresh()->only(['rating_avg', 'reviews_count', 'weighted_rating']);

    $this->actingAs($u)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

    expect(User::find($u->id))->toBeNull();
    $review = Review::find($mine->id);
    expect($review)->not->toBeNull()->and($review->user_id)->toBeNull()->and($review->rating)->toBe(5)
        ->and($review->body)->toBe('A thoughtful review body text.')->and($review->owner_response)->toBe('Thanks!');
    expect($p->fresh()->only(['rating_avg', 'reviews_count', 'weighted_rating']))->toEqual($before);

    $this->get('/products/'.$p->slug)->assertInertia(fn (Assert $page) => $page
        ->where('reviews.data', fn ($rows) => collect($rows)->pluck('author')->contains('Deleted user') && ! collect($rows)->pluck('author_username')->filter()->contains('jane_doe')));
    $this->get('/u/jane_doe')->assertNotFound();
});

it('deleting an account removes votes with consistent counters, helpful votes, bookmarks and notifications', function () {
    $u = profiled();
    $other = User::factory()->create();
    [$p1, $p2] = [Product::factory()->published()->create(), Product::factory()->published()->create()];
    $author = User::factory()->create();
    $review = writeReview($author, $p1);

    $vote = app(\App\Domain\Community\Actions\ToggleProductVote::class);
    $vote->handle($u, $p1);
    $vote->handle($u, $p2);
    $vote->handle($other, $p1);
    app(\App\Domain\Community\Actions\ToggleReviewHelpful::class)->handle($u, $review, true);
    app(\App\Domain\Community\Actions\ToggleReviewHelpful::class)->handle($other, $review, true);
    app(\App\Domain\Community\Actions\SetBookmark::class)->handle($u, $p1, true);
    \App\Domain\Community\Services\Notifier::send($u, new \App\Notifications\ReviewReceived(1, $p1->id, 'X', 'x', 5), 'review:1');
    expect($p1->fresh()->votes_count)->toBe(2)->and($review->fresh()->helpful_count)->toBe(2);

    app(DeleteUserAccount::class)->handle($u);

    expect($p1->fresh()->votes_count)->toBe(1)->and($p2->fresh()->votes_count)->toBe(0)
        ->and($review->fresh()->helpful_count)->toBe(1)
        ->and(DB::table('product_votes')->where('user_id', $u->id)->count())->toBe(0)
        ->and(DB::table('review_votes')->where('user_id', $u->id)->count())->toBe(0)
        ->and(DB::table('bookmarks')->where('user_id', $u->id)->count())->toBe(0)
        ->and(DB::table('notifications')->where('notifiable_id', $u->id)->count())->toBe(0)
        ->and(DB::table('notification_dedupes')->where('user_id', $u->id)->count())->toBe(0)
        ->and(DB::table('profiles')->where('user_id', $u->id)->count())->toBe(0);
});

it('deleting an account anonymises hidden and self-deleted reviews too and detaches owned products', function () {
    $u = profiled();
    $p = Product::factory()->published()->create(['owner_id' => $u->id]);
    $q = Product::factory()->published()->create();
    $r = writeReview($u, $q);
    $r->delete();
    $r2 = writeReview($u, Product::factory()->published()->create());
    $r2->forceFill(['hidden_at' => now()])->save();

    app(DeleteUserAccount::class)->handle($u);

    expect(Review::withTrashed()->whereIn('id', [$r->id, $r2->id])->pluck('user_id')->filter()->count())->toBe(0)
        ->and($p->fresh()->owner_id)->toBeNull();
});
