<?php

use App\Domain\Admin\Services\Settings;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $settings = app(Settings::class);
    $settings->set('oauth_github_enabled', true, public: true);
    $settings->set('oauth_github_client_id', 'github-cid');
    $settings->set('oauth_github_client_secret', 'github-secret', secret: true);
});

function fakeGithub(string $email, bool $verified = true): void
{
    Http::preventStrayRequests();
    Http::fake([
        'https://github.com/login/oauth/access_token' => Http::response(['access_token' => 'gh-token']),
        'https://api.github.com/user' => Http::response(['id' => 1, 'login' => 'octo', 'name' => 'Octo Cat', 'email' => $email, 'avatar_url' => null]),
        'https://api.github.com/user/emails' => Http::response([['email' => $email, 'primary' => true, 'verified' => $verified]]),
    ]);
}

function githubCallback(): \Illuminate\Testing\TestResponse
{
    return test()->withSession(['oauth_state_github' => 'state-1'])->get('/auth/github/callback?code=abc&state=state-1');
}

test('enabled flow creates a verified user with the user role', function () {
    fakeGithub('octo@example.com');

    githubCallback()->assertRedirect('/dashboard');

    $user = User::where('email', 'octo@example.com')->firstOrFail();
    expect($user->hasRole('user'))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->profile)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

test('an existing account that never proved its email is refused', function () {
    $user = User::factory()->unverified()->create(['email' => 'taken@example.com']);
    fakeGithub('taken@example.com');

    githubCallback()->assertRedirect('/login')->assertSessionHas('toast.variant', 'error');
    $this->assertGuest();
    expect($user->fresh()->github_id)->toBeNull();
});

test('an account linked to another GitHub identity is never re-pointed', function () {
    $user = User::factory()->create(['email' => 'taken@example.com']);
    $user->forceFill(['github_id' => '999'])->save();
    fakeGithub('taken@example.com');

    githubCallback()->assertRedirect('/login')->assertSessionHas('toast.variant', 'error');
    $this->assertGuest();
    expect($user->fresh()->github_id)->toBe('999');
});

test('an email GitHub has not verified creates no account', function () {
    fakeGithub('octo@example.com', verified: false);

    githubCallback()->assertRedirect('/login');
    $this->assertGuest();
    expect(User::where('email', 'octo@example.com')->exists())->toBeFalse();
});

test('provider failure and a wrong state redirect to login', function () {
    Http::fake(['*' => Http::response('', 500)]);
    githubCallback()->assertRedirect('/login')->assertSessionHas('toast.variant', 'error');

    $this->withSession(['oauth_state_github' => 'state-1'])->get('/auth/github/callback?code=abc&state=other')->assertRedirect('/login');
    $this->assertGuest();
});
