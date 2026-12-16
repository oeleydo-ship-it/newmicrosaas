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

it('uploads and streams custom PNG and sanitized SVG logos, rejects PHP, and supports removal', function () {
    Storage::fake('local');
    $admin = makeSettingsAdmin();

    // Reject PHP executable uploads
    $php = UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1; ?>');
    $this->actingAs($admin)
        ->post('/admin/settings/logo', ['logo' => $php])
        ->assertSessionHasErrors('logo');

    // Accept SVG upload and strip embedded <script> tags
    $svg = UploadedFile::fake()->createWithContent('brand.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><script>alert(1)</script><circle cx="12" cy="12" r="10"/></svg>');
    $this->actingAs($admin)
        ->post('/admin/settings/logo', ['logo' => $svg])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $svgUrl = app(Settings::class)->public('app_logo_url');
    expect($svgUrl)->toStartWith('/media/branding/logo-')->toEndWith('.svg');
    $svgPath = app(Settings::class)->get('app_logo_path');
    expect(Storage::disk('local')->get($svgPath))->not->toContain('<script');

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

it('restricts AI and Screenshot API configuration strictly to super_admin and encrypts secrets', function () {
    $admin = roleUser('admin');
    $super = roleUser('super_admin');

    // Regular admin cannot modify AI or Screenshot API config
    $this->actingAs($admin)
        ->put('/admin/settings', [
            'ai_driver' => 'openai',
            'openai_api_key' => 'sk-test-secret-key-123',
        ])
        ->assertForbidden();

    // Super Admin can save AI and Screenshot API config
    $this->actingAs($super)
        ->put('/admin/settings', [
            'ai_driver' => 'openai',
            'ai_model' => 'gpt-4o',
            'openai_api_key' => 'sk-test-secret-key-123',
            'openai_base_url' => 'https://api.openai.com/v1',
            'ai_temperature' => 0.3,
            'ai_enrichment_instructions' => 'Highlight developer workflows clearly.',
            'screenshot_enabled' => true,
            'screenshot_service_url' => 'http://screenshot-service:3000',
            'screenshot_service_token' => 'super-secret-ss-token-999',
        ])
        ->assertRedirect();

    $rawKey = PlatformSetting::where('key', 'openai_api_key')->firstOrFail();
    expect($rawKey->is_secret)->toBeTrue();
    expect($rawKey->value)->not->toContain('sk-test-secret-key-123');

    $rawToken = PlatformSetting::where('key', 'screenshot_service_token')->firstOrFail();
    expect($rawToken->is_secret)->toBeTrue();
    expect($rawToken->value)->not->toContain('super-secret-ss-token-999');

    app(RuntimeConfig::class)->apply();
    expect(config('ai.driver'))->toBe('openai');
    expect(config('ai.model'))->toBe('gpt-4o');
    expect(config('ai.openai.api_key'))->toBe('sk-test-secret-key-123');
    expect(config('ai.openai.base_url'))->toBe('https://api.openai.com/v1');
    expect(config('ai.enrichment_instructions'))->toBe('Highlight developer workflows clearly.');
    expect(config('screenshots.driver'))->toBe('http');
    expect(config('screenshots.token'))->toBe('super-secret-ss-token-999');

    // Secrets are never leaked to the admin settings Inertia page
    $page = $this->actingAs($super)->get('/admin/settings')->assertOk();
    expect($page->getContent())->not->toContain('sk-test-secret-key-123');
    expect($page->getContent())->not->toContain('super-secret-ss-token-999');
});
