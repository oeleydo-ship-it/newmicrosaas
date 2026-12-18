<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\Page;
use App\Domain\Discovery\Jobs\SitemapGenerator;
use App\Domain\Launch\Actions\ActivateScheduledLaunches;
use App\Domain\Launch\Actions\ScheduleLaunch;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Services\LaunchSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

it('automatically activates scheduled launches when their selected launch date arrives', function () {
    $owner = roleUser('user', ['email_verified_at' => now()]);
    $product = Product::factory()->create([
        'owner_id' => $owner->id,
        'status' => ProductStatus::Published,
    ]);

    // Scheduling for today with 00:00 immediately activates to Live.
    $today = LaunchSettings::today()->toDateString();
    $liveLaunch = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => $today,
        'launch_time' => '00:00',
        'tagline' => 'Launching today automatically',
    ]);
    expect($liveLaunch->status)->toBe(LaunchStatus::Live);

    // A previously scheduled launch whose scheduled_at has arrived flips to Live on /launches visit.
    $product2 = Product::factory()->create([
        'owner_id' => $owner->id,
        'status' => ProductStatus::Published,
    ]);
    $dueLaunch = Launch::query()->create([
        'product_id' => $product2->id,
        'created_by' => $owner->id,
        'slug' => 'due-auto-launch',
        'status' => LaunchStatus::Scheduled,
        'tagline' => 'Auto-launch test',
        'launch_date' => $today,
        'scheduled_at' => now()->subMinutes(5),
        'ends_at' => now()->addHours(20),
    ]);

    Cache::forget('launches:auto_sync_lock');
    $this->get('/launches')->assertOk();

    expect($dueLaunch->fresh()->status)->toBe(LaunchStatus::Live);
    expect($dueLaunch->fresh()->activated_at)->not->toBeNull();
});

it('creates, edits, renders, and indexes CMS pages with SEO controls', function () {
    Storage::fake('local');
    $admin = roleUser('super_admin', ['email_verified_at' => now()]);

    $this->actingAs($admin)
        ->post('/admin/pages', [
            'title' => 'Pricing & Plans',
            'slug' => 'pricing',
            'excerpt' => 'Simple transparent pricing for founders.',
            'content' => "## Plans\n\nStart free and upgrade when ready.",
            'status' => 'published',
            'meta_title' => 'Pricing & Plans — NewMicroSaas',
            'meta_description' => 'Compare free and featured listing plans for SaaS founders.',
            'show_in_nav' => true,
            'show_in_footer' => true,
            'footer_group' => 'Company',
            'sort_order' => 1,
        ])
        ->assertRedirect('/admin/pages');

    $page = Page::query()->where('slug', 'pricing')->first();
    expect($page)->not->toBeNull();
    expect($page->meta_title)->toBe('Pricing & Plans — NewMicroSaas');

    $this->get('/p/pricing')->assertOk();

    // Update page
    $this->actingAs($admin)
        ->put("/admin/pages/{$page->id}", [
            'title' => 'Updated Pricing',
            'slug' => 'pricing',
            'content' => 'Updated body content.',
            'status' => 'published',
            'footer_group' => 'Company',
        ])
        ->assertRedirect('/admin/pages');

    expect($page->fresh()->title)->toBe('Updated Pricing');

    // Sitemap includes published CMS pages
    $chunks = (new SitemapGenerator)->handle();
    expect($chunks)->toContain('pages-1.xml');
});

it('manages blog posts, generates AI/Auto-Blog SEO posts, and publishes scheduled posts', function () {
    Storage::fake('local');
    config()->set('ai.driver', 'mock');

    $admin = roleUser('super_admin', ['email_verified_at' => now()]);
    Product::factory()->count(2)->create(['status' => ProductStatus::Published]);

    // Generate AI SEO post (uses deterministic directory-grounded fallback in mock mode)
    $this->actingAs($admin)
        ->post('/admin/blog/generate-ai', [
            'topic' => 'Best AI Workflow Tools for Startups',
            'focus_keyword' => 'ai workflow tools',
            'format' => 'roundup',
            'auto_publish' => true,
        ])
        ->assertRedirect();

    $post = BlogPost::query()->first();
    expect($post)->not->toBeNull();
    expect($post->is_ai_generated)->toBeTrue();
    expect($post->status)->toBe('published');
    expect($post->seo_score)->toBeGreaterThanOrEqual(70);
    expect($post->faq_schema)->toBeArray()->not->toBeEmpty();

    $this->get('/blog')->assertOk();
    $this->get("/blog/{$post->slug}")->assertOk();

    // Auto-blog scheduler settings + CLI command
    $this->actingAs($admin)
        ->put('/admin/blog/autoblog', [
            'enabled' => true,
            'frequency' => 'daily',
            'format' => 'guide',
            'tone' => 'clear and practical',
            'auto_publish' => true,
            'topics' => "How to Launch a Micro-SaaS in 2026\nTop Indie Hacker Tools",
        ])
        ->assertRedirect();

    Artisan::call('blog:auto-generate', ['--force' => true]);
    expect(BlogPost::query()->count())->toBe(2);

    // Sitemap includes published blog posts
    $chunks = (new SitemapGenerator)->handle();
    expect($chunks)->toContain('blog-1.xml');
});

it('allows submitters to launch submitted products and create standalone launches without separate submission', function () {
    $user = roleUser('user', ['email_verified_at' => now()]);
    $submittedProduct = Product::factory()->create([
        'owner_id' => null,
        'submitted_by' => $user->id,
        'status' => ProductStatus::Published,
    ]);

    $today = LaunchSettings::today()->toDateString();

    // Submitter can schedule a launch for their submitted product even when owner_id is null
    $this->actingAs($user)
        ->post('/owner/launches', [
            'mode' => 'existing',
            'product_id' => $submittedProduct->id,
            'launch_date' => $today,
            'launch_time' => '00:00',
            'tagline' => 'Submitted product launch',
        ])
        ->assertRedirect('/owner/launches');

    expect(Launch::query()->where('product_id', $submittedProduct->id)->first()?->status)->toBe(LaunchStatus::Live);

    // Standalone launch without submitting via /submit first
    $this->actingAs($user)
        ->post('/owner/launches', [
            'mode' => 'new',
            'product_name' => 'Standalone Rocket',
            'website_url' => 'https://standalone-rocket.example.com',
            'launch_date' => $today,
            'launch_time' => '00:00',
            'tagline' => 'Launched directly without separate submission',
            'alternatives_to' => ['Product Hunt'],
        ])
        ->assertRedirect('/owner/launches');

    $standalone = Product::query()->where('name', 'Standalone Rocket')->first();
    expect($standalone)->not->toBeNull();
    expect(Launch::query()->where('product_id', $standalone->id)->first()?->status)->toBe(LaunchStatus::Live);
});

it('uploads and streams blog cover/inline images (PNG and sanitized SVG)', function () {
    Storage::fake('local');
    config()->set('screenshots.disk', 'local');

    $admin = roleUser('super_admin', ['email_verified_at' => now()]);
    $svg = \Illuminate\Http\UploadedFile::fake()->createWithContent(
        'hero.svg',
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="120" height="60"/></svg>'
    );

    $upload = $this->actingAs($admin)
        ->postJson('/admin/blog/upload-image', ['file' => $svg])
        ->assertOk()
        ->assertJsonStructure(['url', 'message']);

    $url = (string) $upload->json('url');
    expect($url)->toStartWith('/media/blog/img-');

    $stream = $this->get($url)->assertOk();
    expect($stream->headers->get('Content-Type'))->toContain('image/svg+xml');
    expect($stream->headers->get('Content-Security-Policy'))->toContain('sandbox');

    // Also test raster PNG upload & streaming
    $im = imagecreatetruecolor(200, 120);
    imagefilledrectangle($im, 0, 0, 200, 120, imagecolorallocate($im, 241, 90, 41));
    ob_start();
    imagepng($im);
    $pngBytes = (string) ob_get_clean();
    imagedestroy($im);

    $pngFile = \Illuminate\Http\UploadedFile::fake()->createWithContent('cover.png', $pngBytes);
    $pngUpload = $this->actingAs($admin)
        ->postJson('/admin/blog/upload-image', ['file' => $pngFile])
        ->assertOk()
        ->assertJsonStructure(['url', 'message']);
    $pngUrl = (string) $pngUpload->json('url');
    expect($pngUrl)->toStartWith('/media/blog/img-');
    $this->get($pngUrl)->assertOk();

    // Can save a blog post with rich text HTML + uploaded /media/blog/... cover image, stripping scripts/XSS
    $this->actingAs($admin)
        ->post('/admin/blog', [
            'title' => 'Visual Guide to AI Tools',
            'slug' => 'visual-guide-ai-tools',
            'content' => "<h2>Overview</h2><p><strong>Great</strong> tools with <a href=\"javascript:alert(1)\">bad link</a> and <a href=\"/products/demo\">good link</a>.</p><script>alert(1)</script><figure><img src=\"{$url}\" alt=\"Hero\" /></figure>",
            'cover_image_url' => $url,
            'og_image_url' => $url,
            'status' => 'published',
        ])
        ->assertRedirect();

    $saved = BlogPost::query()->where('slug', 'visual-guide-ai-tools')->first();
    expect($saved?->cover_image_url)->toBe($url);
    expect($saved?->content)->toContain('<h2>Overview</h2>');
    expect($saved?->content)->toContain('<strong>Great</strong>');
    expect($saved?->content)->toContain('href="/products/demo"');
    expect($saved?->content)->not->toContain('<script');
    expect($saved?->content)->not->toContain('javascript:');
});
