<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('new users can register', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'Password123',
        'password_confirmation' => 'Password123',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('registration sends a verification notification and gates dashboard until verified', function () {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Verify Me',
        'email' => 'verify@example.com',
        'password' => 'Password123',
        'password_confirmation' => 'Password123',
    ]);

    $user = User::where('email', 'verify@example.com')->firstOrFail();
    Notification::assertSentTo($user, VerifyEmail::class);

    $this->get('/dashboard')->assertRedirect('/verify-email');
});
