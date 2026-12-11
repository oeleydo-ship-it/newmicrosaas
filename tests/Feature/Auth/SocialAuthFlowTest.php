<?php

use App\Http\Controllers\Auth\SocialAuthController;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Database\Seeders\RoleSeeder;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialUser;

beforeEach(function () {
    // Real routes are only registered at boot when the flag is on; register the
    // callback here so the controller can be exercised with a mocked Socialite.
    Route::middleware('web')->get('/auth/github/callback', [SocialAuthController::class, 'callback'])
        ->defaults('provider', 'github');
});

function fakeSocial(string $email): void
{
    $social = (new SocialUser)->map(['id' => '1', 'name' => 'Octo Cat', 'nickname' => 'octo', 'email' => $email]);
    Socialite::shouldReceive('driver->user')->andReturn($social);
}

test('enabled flow creates a verified user with the user role', function () {
    fakeSocial('octo@example.com');

    $this->get('/auth/github/callback')->assertRedirect('/dashboard');

    $user = User::where('email', 'octo@example.com')->firstOrFail();
    expect($user->hasRole('user'))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->profile)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

test('existing email is refused', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    fakeSocial('taken@example.com');

    $this->get('/auth/github/callback')->assertRedirect('/login')->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('provider failure redirects to login', function () {
    Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);

    $this->get('/auth/github/callback')->assertRedirect('/login')->assertSessionHasErrors('email');
});
