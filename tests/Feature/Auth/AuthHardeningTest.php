<?php

use App\Domain\Admin\Services\Settings;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

function hardeningEnableGoogle(array $userinfo): void
{
    $settings = app(Settings::class);
    $settings->set('oauth_google_enabled', true, secret: false, public: true);
    $settings->set('oauth_google_client_id', 'google-cid');
    $settings->set('oauth_google_client_secret', 'google-csec', secret: true);
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'g-token']),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response($userinfo),
    ]);
}

function hardeningGoogleCallback($test)
{
    $redirect = $test->get('/auth/google/redirect')->assertRedirect();
    parse_str((string) parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);

    return $test->get('/auth/google/callback?code=c&state='.$query['state']);
}

it('does not reveal whether an email is registered on the forgot-password form', function () {
    Notification::fake();
    User::factory()->create(['email' => 'known@example.test']);

    $known = $this->post('/forgot-password', ['email' => 'known@example.test']);
    $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.test']);

    $known->assertSessionHasNoErrors();
    $unknown->assertSessionHasNoErrors();
    expect(session('status'))->toBe($known->getSession()->get('status'));
});

it('rejects weak passwords on registration', function () {
    $this->post('/register', [
        'name' => 'Weak', 'email' => 'weak@example.test', 'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasErrors('password');
    $this->assertGuest();
});

it('rate limits registration per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/register', ['name' => 'x', 'email' => "bad{$i}", 'password' => 'x', 'password_confirmation' => 'y']);
    }
    $this->post('/register', ['name' => 'x', 'email' => 'bad6', 'password' => 'x', 'password_confirmation' => 'y'])->assertStatus(429);
});

it('refuses a Google login whose email Google has not verified', function () {
    hardeningEnableGoogle(['sub' => 'g-1', 'email' => 'victim@example.test', 'email_verified' => false, 'name' => 'X']);

    hardeningGoogleCallback($this)->assertRedirect('/login');
    $this->assertGuest();
    expect(User::where('email', 'victim@example.test')->exists())->toBeFalse();
});

it('does not link Google to an existing account that never verified its email (pre-hijack)', function () {
    $squatter = User::factory()->unverified()->create(['email' => 'victim@example.test']);
    hardeningEnableGoogle(['sub' => 'g-2', 'email' => 'victim@example.test', 'email_verified' => true, 'name' => 'Victim']);

    hardeningGoogleCallback($this)->assertRedirect('/login');
    $this->assertGuest();
    expect($squatter->fresh()->google_id)->toBeNull()->and($squatter->fresh()->email_verified_at)->toBeNull();
});

it('links Google to an existing verified account with the same email', function () {
    $user = User::factory()->create(['email' => 'jane@example.test']);
    hardeningEnableGoogle(['sub' => 'g-3', 'email' => 'jane@example.test', 'email_verified' => true, 'name' => 'Jane']);

    hardeningGoogleCallback($this)->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->google_id)->toBe('g-3');
});

it('404s OAuth routes when the provider is disabled', function () {
    $this->get('/auth/google/redirect')->assertNotFound();
    $this->get('/auth/github/callback')->assertNotFound();
});
