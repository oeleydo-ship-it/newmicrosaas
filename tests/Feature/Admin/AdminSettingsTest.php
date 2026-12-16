<?php

use App\Domain\Admin\Models\PlatformSetting;
use App\Domain\Admin\Services\RuntimeConfig;
use App\Domain\Admin\Services\Settings;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

function makeSettingsAdmin(): User
{
    return roleUser('admin');
}

it('saves general settings publicly and applies app_name to runtime config', function () {
    $admin = makeSettingsAdmin();

    $this->actingAs($admin)
        ->put('/admin/settings', [
            'app_name' => 'Nova AI Hub',
            'app_tagline' => 'Best AI tools curated daily.',
            'app_description' => 'Curated AI tools directory.',
        ])
        ->assertRedirect();

    $settings = app(Settings::class);
    expect($settings->public('app_name'))->toBe('Nova AI Hub');
    expect($settings->public('app_tagline'))->toBe('Best AI tools curated daily.');
    expect(config('app.name'))->toBe('Nova AI Hub');
});

it('uploads and streams a custom PNG logo, rejects SVG, and supports removal', function () {
    Storage::fake('local');
    $admin = makeSettingsAdmin();

    // Reject SVG uploads
    $svg = UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $this->actingAs($admin)
        ->post('/admin/settings/logo', ['logo' => $svg])
        ->assertSessionHasErrors('logo');

    // Accept PNG upload
    $png = UploadedFile::fake()->image('brand.png', 128, 128);
    $this->actingAs($admin)
        ->post('/admin/settings/logo', ['logo' => $png])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $logoUrl = app(Settings::class)->public('app_logo_url');
    expect($logoUrl)->toStartWith('/media/branding/logo-');

    $this->get($logoUrl)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Remove logo
    $this->actingAs($admin)
        ->delete('/admin/settings/logo')
        ->assertRedirect();

    expect(app(Settings::class)->public('app_logo_url'))->toBeNull();
});

it('stores SMTP and Stripe secrets encrypted, masks them in admin UI, and applies runtime config', function () {
    $admin = makeSettingsAdmin();

    $this->actingAs($admin)
        ->put('/admin/settings', [
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 587,
            'smtp_username' => 'postmaster@example.test',
            'smtp_password' => 'super-secret-smtp-pass',
            'smtp_encryption' => 'tls',
            'mail_from_address' => 'noreply@example.test',
            'mail_from_name' => 'Nova Mail',
            'require_email_verification' => false,
            'monetization_enabled' => true,
            'payment_gateway' => 'stripe',
            'stripe_publishable_key' => 'pk_test_12345',
            'stripe_secret' => 'sk_test_secret_999',
            'stripe_webhook_secret' => 'whsec_secret_888',
            'monetization_currency' => 'eur',
        ])
        ->assertRedirect();

    // Verify encrypted in DB (raw value does not contain plaintext)
    $rawSmtp = PlatformSetting::where('key', 'smtp_password')->firstOrFail();
    expect($rawSmtp->is_secret)->toBeTrue();
    expect($rawSmtp->value)->not->toContain('super-secret-smtp-pass');

    $rawStripe = PlatformSetting::where('key', 'stripe_secret')->firstOrFail();
    expect($rawStripe->is_secret)->toBeTrue();
    expect($rawStripe->value)->not->toContain('sk_test_secret_999');

    // RuntimeConfig applied values
    app(RuntimeConfig::class)->apply();
    expect(config('mail.mailers.smtp.host'))->toBe('smtp.example.test');
    expect(config('mail.mailers.smtp.password'))->toBe('super-secret-smtp-pass');
    expect(config('monetization.enabled'))->toBeTrue();
    expect(config('monetization.currency'))->toBe('eur');
    expect(config('monetization.stripe.secret'))->toBe('sk_test_secret_999');
    expect(config('monetization.stripe.webhook_secret'))->toBe('whsec_secret_888');

    // Admin settings page never exposes plaintext secrets
    $response = $this->actingAs($admin)->get('/admin/settings');
    $response->assertOk();
    expect($response->getContent())->not->toContain('super-secret-smtp-pass');
    expect($response->getContent())->not->toContain('sk_test_secret_999');
    expect($response->getContent())->not->toContain('whsec_secret_888');
});

it('sends a test SMTP email and honors require_email_verification toggle on registration', function () {
    Mail::fake();
    $admin = makeSettingsAdmin();

    $this->actingAs($admin)
        ->post('/admin/settings/smtp/test', ['to' => 'verify@example.test'])
        ->assertRedirect();

    // Disable email verification and register a new user as a guest
    app(Settings::class)->set('require_email_verification', false);
    auth()->logout();

    $this->post('/register', [
        'name' => 'Auto Verified User',
        'email' => 'autoverified@example.test',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect('/dashboard');

    $user = User::where('email', 'autoverified@example.test')->firstOrFail();
    expect($user->email_verified_at)->not->toBeNull();
});
