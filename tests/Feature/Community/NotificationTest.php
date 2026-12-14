<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\Review;
use App\Domain\Community\Services\NotificationPreferences;
use App\Domain\Community\Services\Notifier;
use App\Models\User;
use App\Notifications\ReviewReceived;
use App\Notifications\ReviewResponded;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function ownedProduct(?User $owner = null): Product
{
    return Product::factory()->published()->create(['owner_id' => ($owner ?? User::factory()->create())->id]);
}

function reviewPayload(): array
{
    return ['rating' => 5, 'title' => 'Great', 'body' => 'Really useful tool for the whole team.'];
}

it('dedupes on (user, type, subject): the same subject notifies once', function () {
    $user = User::factory()->create();
    $n = fn () => new ReviewReceived(1, 1, 'Acme', 'acme', 5);

    expect(Notifier::send($user, $n(), 'review:1'))->toBeTrue()
        ->and(Notifier::send($user, $n(), 'review:1'))->toBeFalse()
        ->and(Notifier::send($user, $n(), 'review:2'))->toBeTrue();

    expect($user->notifications()->count())->toBe(2);
});

it('the database unique constraint, not just a check, rejects a duplicate key', function () {
    $user = User::factory()->create();
    $row = ['user_id' => $user->id, 'type' => 'review_received', 'subject' => 'review:9'];
    DB::table('notification_dedupes')->insert($row);

    expect(fn () => DB::transaction(fn () => DB::table('notification_dedupes')->insert($row)))->toThrow(\Illuminate\Database\UniqueConstraintViolationException::class);
    // Other users, other types and other subjects are unaffected.
    DB::table('notification_dedupes')->insert(['subject' => 'review:10'] + $row);
    DB::table('notification_dedupes')->insert(['type' => 'review_response'] + $row);
    expect(DB::table('notification_dedupes')->count())->toBe(3);
});

it('a rolled-back transaction releases the dedupe key', function () {
    $user = User::factory()->create();
    try {
        DB::transaction(function () use ($user) {
            Notifier::send($user, new ReviewReceived(1, 1, 'Acme', 'acme', 5), 'review:1');
            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect(Notifier::send($user, new ReviewReceived(1, 1, 'Acme', 'acme', 5), 'review:1'))->toBeTrue();
});

it('a new review notifies the product owner once, in-app and by mail', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $p = ownedProduct($owner);
    $author = User::factory()->create();

    $this->actingAs($author)->postJson("/products/{$p->slug}/reviews", reviewPayload())->assertCreated();

    Notification::assertSentToTimes($owner, ReviewReceived::class, 1);
    Notification::assertSentTo($owner, ReviewReceived::class, fn ($n, $channels) => $channels === ['mail', 'database']);
    Notification::assertNothingSentTo($author);
});

it('products without an owner notify nobody', function () {
    Notification::fake();
    $p = Product::factory()->published()->create();
    $this->actingAs(User::factory()->create())->postJson("/products/{$p->slug}/reviews", reviewPayload())->assertCreated();

    Notification::assertNothingSent();
});

it('the owner\'s response notifies the review author once, even when the response is edited', function () {
    $owner = User::factory()->create();
    $p = ownedProduct($owner);
    $author = User::factory()->create();
    $this->actingAs($author)->postJson("/products/{$p->slug}/reviews", reviewPayload())->assertCreated();
    $review = Review::sole();

    Notification::fake();
    $this->actingAs($owner)->putJson("/reviews/{$review->id}/response", ['body' => 'Thank you!'])->assertOk();
    $this->actingAs($owner)->putJson("/reviews/{$review->id}/response", ['body' => 'Thank you, really!'])->assertOk();

    Notification::assertSentToTimes($author, ReviewResponded::class, 1);
});

it('a disabled email preference suppresses the mail but keeps the in-app notification', function () {
    $owner = User::factory()->create();
    NotificationPreferences::update($owner, ['review_received' => false]);
    $p = ownedProduct($owner);

    expect((new ReviewReceived(1, $p->id, 'Acme', 'acme', 4))->via($owner))->toBe(['database']);

    $this->actingAs(User::factory()->create())->postJson("/products/{$p->slug}/reviews", reviewPayload())->assertCreated();
    expect($owner->notifications()->count())->toBe(1);

    Notification::fake();
    $this->actingAs(User::factory()->create())->postJson("/products/{$p->slug}/reviews", reviewPayload())->assertCreated();
    Notification::assertSentTo($owner, ReviewReceived::class, fn ($n, $channels) => $channels === ['database']);
});

it('preferences are per type and default to on', function () {
    $user = User::factory()->create();
    expect(NotificationPreferences::forUser($user))->toBe(array_fill_keys(NotificationPreferences::types(), true));

    NotificationPreferences::update($user, ['review_response' => false, 'nonsense' => false]);
    NotificationPreferences::update($user, ['review_response' => false]);

    expect(NotificationPreferences::mailAllowed($user, 'review_response'))->toBeFalse()
        ->and(NotificationPreferences::mailAllowed($user, 'review_received'))->toBeTrue()
        ->and(DB::table('notification_preferences')->count())->toBe(1);
});

it('settings saves preferences through the form endpoint', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->put('/dashboard/settings/notifications', ['email' => ['review_received' => false, 'product_approved' => true]])->assertRedirect();

    expect(NotificationPreferences::mailAllowed($user, 'review_received'))->toBeFalse()
        ->and(NotificationPreferences::mailAllowed($user, 'product_approved'))->toBeTrue();

    $this->actingAs($user)->get('/dashboard/settings')->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard/Settings')
        ->where('notification_types.2.type', 'review_received')
        ->where('notification_types.2.email', false));
});

it('lists, reads and bulk-reads only the user\'s own notifications', function () {
    [$a, $b] = [User::factory()->create(), User::factory()->create()];
    Notifier::send($a, new ReviewReceived(1, 1, 'Acme', 'acme', 5), 'review:1');
    Notifier::send($a, new ReviewReceived(2, 1, 'Acme', 'acme', 3), 'review:2');
    Notifier::send($b, new ReviewReceived(3, 1, 'Acme', 'acme', 3), 'review:3');
    $first = $a->notifications()->first();

    $this->actingAs($a)->get('/dashboard/notifications')->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard/Notifications')->has('notifications.data', 2)->where('unread', 2));

    $this->actingAs($b)->post("/dashboard/notifications/{$first->id}/read")->assertNotFound();
    $this->actingAs($a)->post("/dashboard/notifications/{$first->id}/read")->assertRedirect();
    expect($a->unreadNotifications()->count())->toBe(1);

    $this->actingAs($a)->post('/dashboard/notifications/read')->assertRedirect();
    expect($a->unreadNotifications()->count())->toBe(0)->and($b->unreadNotifications()->count())->toBe(1);
});
