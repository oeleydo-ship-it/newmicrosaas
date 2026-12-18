<?php

use App\Domain\Admin\Services\Settings;
use App\Models\User;
use Illuminate\Support\Facades\Http;

it('lets admins add team members and moderators, update roles, and use the moderation hub', function () {
    $super = roleUser('super_admin');

    // Create a moderator account
    $this->actingAs($super)
        ->post('/admin/users', [
            'name' => 'Sam Moderator',
            'email' => 'sam.mod@example.test',
            'password' => 'StrongPass123!',
            'role' => 'moderator',
        ])
        ->assertRedirect();

    $mod = User::where('email', 'sam.mod@example.test')->firstOrFail();
    expect($mod->hasRole('moderator'))->toBeTrue();
    expect($mod->email_verified_at)->not->toBeNull();

    // Moderator can open the moderation hub with live data
    $this->actingAs($mod)->get('/moderation')->assertOk();

    // Super admin promotes moderator to admin, then removes them
    $this->actingAs($super)
        ->put("/admin/users/{$mod->id}/role", ['role' => 'admin'])
        ->assertRedirect();
    $mod->refresh();
    expect($mod->hasRole('admin'))->toBeTrue();

    $this->actingAs($super)
        ->delete("/admin/users/{$mod->id}")
        ->assertRedirect();
    expect(User::whereKey($mod->id)->exists())->toBeFalse();
});

it('honors require_email_verification toggle dynamically for existing unverified users', function () {
    $unverified = User::factory()->unverified()->create();

    // Enabled by default -> redirects to /verify-email
    app(Settings::class)->set('require_email_verification', true);
    $this->actingAs($unverified)->get('/submit')->assertRedirect('/verify-email');

    // Disabled -> unverified user can access /submit immediately
    app(Settings::class)->set('require_email_verification', false);
    $this->actingAs($unverified)->get('/submit')->assertOk();
});

it('authenticates users via Google and GitHub OAuth callbacks with CSRF state verification', function () {
    $settings = app(Settings::class);
    $settings->set('oauth_google_enabled', true, secret: false, public: true);
    $settings->set('oauth_google_client_id', 'google-cid');
    $settings->set('oauth_google_client_secret', 'google-csec', secret: true);

    $settings->set('oauth_github_enabled', true, secret: false, public: true);
    $settings->set('oauth_github_client_id', 'github-cid');
    $settings->set('oauth_github_client_secret', 'github-csec', secret: true);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'g-token']),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'sub' => 'google-sub-123',
            'email' => 'jane@gmail.com',
            'email_verified' => true,
            'name' => 'Jane Google',
            'picture' => 'https://lh3.googleusercontent.com/avatar.png',
        ]),
        'https://github.com/login/oauth/access_token' => Http::response(['access_token' => 'gh-token']),
        'https://api.github.com/user' => Http::response([
            'id' => 98765,
            'login' => 'devgithub',
            'name' => 'Dev GitHub',
            'email' => null,
            'avatar_url' => 'https://avatars.githubusercontent.com/u/98765',
        ]),
        'https://api.github.com/user/emails' => Http::response([
            ['email' => 'dev@github.test', 'primary' => true, 'verified' => true],
        ]),
    ]);

    // Google OAuth redirect + callback
    $redirect = $this->get('/auth/google/redirect')->assertRedirect();
    parse_str((string) parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query['client_id'])->toBe('google-cid');

    $this->get('/auth/google/callback?code=g-code&state='.$query['state'])
        ->assertRedirect('/dashboard');

    $googleUser = User::where('email', 'jane@gmail.com')->firstOrFail();
    expect($googleUser->google_id)->toBe('google-sub-123');
    expect($googleUser->email_verified_at)->not->toBeNull();

    // GitHub OAuth redirect + callback
    auth()->logout();
    $ghRedirect = $this->get('/auth/github/redirect')->assertRedirect();
    parse_str((string) parse_url($ghRedirect->headers->get('Location'), PHP_URL_QUERY), $ghQuery);
    expect($ghQuery['client_id'])->toBe('github-cid');

    $this->get('/auth/github/callback?code=gh-code&state='.$ghQuery['state'])
        ->assertRedirect('/dashboard');

    $ghUser = User::where('email', 'dev@github.test')->firstOrFail();
    expect($ghUser->github_id)->toBe('98765');
    expect($ghUser->email_verified_at)->not->toBeNull();
});

it('allows super_admin to approve their own submitted product while blocking regular moderators', function () {
    $super = roleUser('super_admin');
    $mod = roleUser('moderator');

    $product = \App\Domain\Catalog\Models\Product::factory()->create([
        'status' => \App\Domain\Catalog\Enums\ProductStatus::Pending,
        'submitted_by' => $super->id,
    ]);
    $submission = \App\Domain\Submission\Models\Submission::create([
        'user_id' => $super->id,
        'product_id' => $product->id,
        'submitted_url' => 'https://own-super.example.com',
        'normalized_url' => 'https://own-super.example.com/',
        'domain' => 'own-super.example.com',
        'status' => \App\Domain\Submission\Enums\SubmissionStatus::Submitted,
        'submitted_at' => now(),
    ]);

    // Super admin can view /admin/products and approve their own submission
    $this->actingAs($super)->get('/admin/products')->assertOk();
    $this->actingAs($super)->post("/admin/submissions/{$submission->id}/approve")->assertRedirect();

    $product->refresh();
    expect($product->status)->toBe(\App\Domain\Catalog\Enums\ProductStatus::Published);

    // Regular moderator still cannot approve their own submission
    $modProduct = \App\Domain\Catalog\Models\Product::factory()->create([
        'status' => \App\Domain\Catalog\Enums\ProductStatus::Pending,
        'submitted_by' => $mod->id,
    ]);
    $modSub = \App\Domain\Submission\Models\Submission::create([
        'user_id' => $mod->id,
        'product_id' => $modProduct->id,
        'submitted_url' => 'https://own-mod.example.com',
        'normalized_url' => 'https://own-mod.example.com/',
        'domain' => 'own-mod.example.com',
        'status' => \App\Domain\Submission\Enums\SubmissionStatus::Submitted,
        'submitted_at' => now(),
    ]);
    $this->actingAs($mod)->post("/admin/submissions/{$modSub->id}/approve")->assertForbidden();
});

it('lets a submitter edit an approved submission, resubmit it for moderation, and have it re-approved', function () {
    $super = roleUser('super_admin');
    $product = \App\Domain\Catalog\Models\Product::factory()->published()->create([
        'name' => 'Original Tool',
        'tagline' => 'Old tagline',
        'submitted_by' => $super->id,
    ]);
    $submission = \App\Domain\Submission\Models\Submission::create([
        'user_id' => $super->id,
        'product_id' => $product->id,
        'submitted_url' => 'https://original-tool.example.com',
        'normalized_url' => 'https://original-tool.example.com/',
        'domain' => 'original-tool.example.com',
        'status' => \App\Domain\Submission\Enums\SubmissionStatus::Approved,
        'submitted_at' => now()->subDay(),
        'reviewed_at' => now()->subHours(2),
    ]);

    // Owner can open /submissions/{id}/preview even when Approved
    $this->actingAs($super)->get("/submissions/{$submission->id}/preview")->assertOk();

    // Resubmitting updates the product in place and moves it back to Pending / Submitted
    $this->actingAs($super)
        ->post("/submissions/{$submission->id}/submit", [
            'name' => 'Updated Tool v2',
            'tagline' => 'Fresh updated tagline',
            'description' => 'Updated description for v2.',
            'categories' => [],
            'tags' => ['ai'],
            'features' => ['New feature'],
            'pricing_model' => 'freemium',
            'launch_mode' => 'existing',
            'alternatives_to' => ['Notion'],
            'links' => [],
        ])
        ->assertRedirect("/submissions/{$submission->id}/progress");

    $submission->refresh();
    $product->refresh();
    expect($submission->status)->toBe(\App\Domain\Submission\Enums\SubmissionStatus::Submitted);
    expect($product->status)->toBe(\App\Domain\Catalog\Enums\ProductStatus::Pending);
    expect($product->name)->toBe('Updated Tool v2');

    // Re-approving publishes the updated product again
    $this->actingAs($super)->post("/admin/submissions/{$submission->id}/approve")->assertRedirect();
    $submission->refresh();
    $product->refresh();
    expect($submission->status)->toBe(\App\Domain\Submission\Enums\SubmissionStatus::Approved);
    expect($product->status)->toBe(\App\Domain\Catalog\Enums\ProductStatus::Published);
});

it('allows super_admin and product owner to replace product logo and screenshot via AJAX', function () {
    \Illuminate\Support\Facades\Storage::fake((string) config('screenshots.disk'));

    $super = roleUser('super_admin');
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $stranger = User::factory()->create(['email_verified_at' => now()]);

    $product = \App\Domain\Catalog\Models\Product::factory()->published()->create(['owner_id' => $owner->id]);

    $pngLogo = \Illuminate\Http\UploadedFile::fake()->image('icon.png', 128, 128);
    $pngShot = \Illuminate\Http\UploadedFile::fake()->image('shot.png', 800, 500);

    // Super Admin replaces logo via /admin/products/{id}/assets/logo
    $this->actingAs($super)
        ->postJson("/admin/products/{$product->id}/assets/logo", ['file' => $pngLogo])
        ->assertOk()
        ->assertJsonStructure(['url', 'message']);

    $product->refresh();
    expect($product->logo_path)->toContain("products/{$product->id}/logo-");

    // Owner replaces screenshot via /owner/products/{id}/assets/screenshot
    $this->actingAs($owner)
        ->postJson("/owner/products/{$product->id}/assets/screenshot", ['file' => $pngShot])
        ->assertOk()
        ->assertJsonStructure(['url', 'message']);

    expect($product->images()->count())->toBe(1);

    // Stranger cannot upload to someone else's product
    $this->actingAs($stranger)
        ->postJson("/owner/products/{$product->id}/assets/logo", ['file' => $pngLogo])
        ->assertForbidden();
});
