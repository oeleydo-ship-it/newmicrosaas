<?php

use App\Domain\Admin\Services\Settings;
use App\Http\Middleware\EnsureInstalled;
use App\Models\User;

afterEach(function () {
    EnsureInstalled::$enforceInTests = false;
});

it('redirects first visit to /setup when no users exist, creates Super Admin, and locks /setup permanently', function () {
    EnsureInstalled::$enforceInTests = true;

    // Fresh DB (0 users) redirects homepage to /setup
    $this->get('/')->assertRedirect('/setup');
    $this->get('/setup')->assertOk();

    // Create initial Super Admin
    $this->post('/setup', [
        'site_name' => 'MicroSaaS Launchpad',
        'name' => 'Founder Admin',
        'email' => 'founder@newmicrosaas.com',
        'password' => 'SuperSecurePass123!',
        'password_confirmation' => 'SuperSecurePass123!',
    ])->assertRedirect('/admin/settings');

    $admin = User::where('email', 'founder@newmicrosaas.com')->firstOrFail();
    expect($admin->email_verified_at)->not->toBeNull();
    expect($admin->hasRole('super_admin'))->toBeTrue();
    expect(app(Settings::class)->public('app_name'))->toBe('MicroSaaS Launchpad');

    // Once installed, homepage works normally and /setup is permanently locked
    $this->get('/')->assertOk();
    $this->get('/setup')->assertRedirect('/');

    auth()->logout();
    $this->post('/setup', [
        'name' => 'Attacker',
        'email' => 'attacker@evil.test',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertForbidden();
});

it('requires authenticated and verified email before accessing /submit and serves /register', function () {
    // Registration page is reachable for guests
    $this->get('/register')->assertOk();

    // Guest visiting /submit is redirected to /login
    $this->get('/submit')->assertRedirect('/login');
    $this->post('/submit/analyze', ['url' => 'https://example.com'])->assertRedirect('/login');

    // Unverified user visiting /submit is redirected to /verify-email
    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)->get('/submit')->assertRedirect('/verify-email');

    // Verified user can access /submit
    $verified = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($verified)->get('/submit')->assertOk();
});

it('supports direct manual submission (skip AI), switching a failed submission to manual, and No-AI metadata mode', function () {
    $user = roleUser('user');

    // Direct manual submission skips AI and lands straight on preview
    $res = $this->actingAs($user)
        ->post('/submit/manual', ['url' => 'https://manual-app.example.com'])
        ->assertRedirect();

    $submission = \App\Domain\Submission\Models\Submission::where('user_id', $user->id)->latest('id')->firstOrFail();
    expect($submission->status)->toBe(\App\Domain\Submission\Enums\SubmissionStatus::Ready);
    $res->assertRedirect("/submissions/{$submission->id}/preview");
    $this->actingAs($user)->get("/submissions/{$submission->id}/preview")->assertOk();

    // Failed submission can be switched to manual entry
    $failed = \App\Domain\Submission\Models\Submission::create([
        'user_id' => $user->id,
        'submitted_url' => 'https://failed-site.example.com',
        'normalized_url' => 'https://failed-site.example.com/',
        'domain' => 'failed-site.example.com',
        'status' => \App\Domain\Submission\Enums\SubmissionStatus::Failed,
        'failure_reason' => 'invalid_ai_output',
        'attempts' => 1,
    ]);

    $this->actingAs($user)
        ->post("/submissions/{$failed->id}/manual")
        ->assertRedirect("/submissions/{$failed->id}/preview");

    $failed->refresh();
    expect($failed->status)->toBe(\App\Domain\Submission\Enums\SubmissionStatus::Ready);

    // No-AI mode resolves MetadataOnlyAiClient with 0 tokens
    config(['ai.driver' => 'none']);
    $client = app(\App\Contracts\AiClient::class);
    expect($client)->toBeInstanceOf(\App\Infrastructure\MetadataOnlyAiClient::class);
});
