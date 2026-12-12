<?php

use App\Domain\Newsletter\Mail\ConfirmSubscription;
use App\Domain\Newsletter\Models\NewsletterSubscriber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

function subscribeAndGetToken(string $email = 'Jane@Example.com'): string
{
    $token = null;
    test()->post('/newsletter', ['email' => $email, 'topics' => ['weekly_trending']])->assertRedirect();
    Mail::assertQueued(ConfirmSubscription::class, function ($m) use (&$token) {
        $token = $m->token;

        return true;
    });

    return $token;
}

beforeEach(fn () => Mail::fake());

it('creates a pending subscriber and queues a confirmation mail', function () {
    $token = subscribeAndGetToken();

    $sub = NewsletterSubscriber::firstOrFail();
    expect($sub->email)->toBe('jane@example.com')
        ->and($sub->status)->toBe('pending')
        ->and($sub->topics)->toBe(['weekly_trending'])
        ->and($token)->toHaveLength(64)
        ->and($sub->confirm_token)->not->toBe($token)
        ->and($sub->unsubscribe_token)->toHaveLength(64);
    Mail::assertQueued(ConfirmSubscription::class, 1);
});

it('validates email and topics', function () {
    $this->post('/newsletter', ['email' => 'nope'])->assertSessionHasErrors('email');
    $this->post('/newsletter', ['email' => 'a@b.co', 'topics' => ['bogus']])->assertSessionHasErrors('topics.0');
    expect(NewsletterSubscriber::count())->toBe(0);
});

it('confirms via the link and the token is single use', function () {
    $token = subscribeAndGetToken();

    // GET alone (scanner/prefetch) must not change state.
    $this->get("/newsletter/confirm/{$token}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Newsletter/Status')->where('state', 'confirm')->where('token', $token));
    expect(NewsletterSubscriber::first()->status)->toBe('pending');

    $this->post("/newsletter/confirm/{$token}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Newsletter/Status')->where('state', 'confirmed'));
    expect(NewsletterSubscriber::first()->status)->toBe('confirmed');

    $this->post("/newsletter/confirm/{$token}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Newsletter/Status')->where('state', 'invalid'));
    $this->get("/newsletter/confirm/{$token}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('state', 'invalid'));
    $this->post('/newsletter/confirm/'.str_repeat('a', 64))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('state', 'invalid'));
});

it('unsubscribes via the link', function () {
    $token = subscribeAndGetToken();
    $this->post("/newsletter/confirm/{$token}");
    $sub = NewsletterSubscriber::first();

    $this->get("/newsletter/unsubscribe/{$sub->unsubscribe_token}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('state', 'unsubscribe'));
    expect($sub->fresh()->status)->toBe('confirmed');

    $this->post("/newsletter/unsubscribe/{$sub->unsubscribe_token}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('state', 'unsubscribed'));
    expect($sub->fresh()->status)->toBe('unsubscribed');

    $this->get('/newsletter/unsubscribe/'.str_repeat('b', 64))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('state', 'invalid'));
});

it('does not reveal existing emails and avoids duplicate mails within an hour', function () {
    $token = subscribeAndGetToken();
    $first = $this->post('/newsletter', ['email' => 'jane@example.com']);
    Mail::assertQueued(ConfirmSubscription::class, 1); // no duplicate within the hour

    $this->post("/newsletter/confirm/{$token}");
    $again = $this->post('/newsletter', ['email' => 'JANE@example.com']);

    Mail::assertQueued(ConfirmSubscription::class, 1);
    expect($again->getSession()->get('newsletter'))->toBe($first->getSession()->get('newsletter'));
    expect(NewsletterSubscriber::count())->toBe(1);
    expect(NewsletterSubscriber::first()->status)->toBe('confirmed');
});

it('resends a confirmation after an hour for pending subscribers', function () {
    subscribeAndGetToken();
    NewsletterSubscriber::query()->update(['confirmation_sent_at' => now()->subHours(2)]);

    $this->post('/newsletter', ['email' => 'jane@example.com'])->assertRedirect();

    Mail::assertQueued(ConfirmSubscription::class, 2);
});

it('enforces case-insensitive email uniqueness in the database', function () {
    NewsletterSubscriber::create(['email' => 'x@y.co', 'confirm_token' => 'a', 'unsubscribe_token' => 'u1']);
    NewsletterSubscriber::create(['email' => 'X@Y.co', 'confirm_token' => 'b', 'unsubscribe_token' => 'u2']);
})->throws(UniqueConstraintViolationException::class);

it('throttles subscriptions to 5 per minute per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/newsletter', ['email' => "u{$i}@example.com"])->assertRedirect();
    }
    $this->post('/newsletter', ['email' => 'u6@example.com'])->assertStatus(429);
});

it('returns JSON for fetch submissions and 422 with topic errors', function () {
    $this->postJson('/newsletter', ['email' => 'j@example.com'])->assertOk()->assertJsonStructure(['message']);
    $this->postJson('/newsletter', ['email' => 'k@example.com', 'topics' => ['x']])->assertStatus(422)->assertJsonValidationErrors('topics.0');
});
