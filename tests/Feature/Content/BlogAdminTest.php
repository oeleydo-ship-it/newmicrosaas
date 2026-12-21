<?php

use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Enums\BlogScheduleStatus as S;
use App\Domain\Content\Jobs\GenerateBlogArticleJob;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogCategory;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTag;
use App\Domain\Content\Models\BlogTopic;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\FakeBlogAi;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-12-20 10:00:00');
});

/** @return array<string, mixed> */
function blogSettingsForm(array $over = []): array
{
    return $over + [
        'enabled' => true, 'mode' => 'scheduled', 'provider' => 'openai', 'model' => null, 'image_provider' => 'none', 'image_model' => null, 'niche' => 'Micro SaaS', 'audience' => 'Founders', 'writing_style' => 'Direct',
        'brand_voice' => '', 'language' => 'English', 'min_words' => 1500, 'max_words' => 2000, 'target_keywords' => ['crm for startups'], 'categories' => ['Guides'], 'topics_to_avoid' => ['gambling'], 'seo_enabled' => true, 'trends_enabled' => false, 'trend_focus' => null,
        'articles_per_period' => 2, 'period' => 'day', 'week_days' => [], 'generation_time' => '02:00', 'publish_times' => ['17:00', '09:00'], 'timezone' => 'Asia/Dubai', 'monthly_budget' => 25.5,
        'daily_article_limit' => 5, 'monthly_article_limit' => 100, 'max_concurrent' => 1, 'catch_up_enabled' => true, 'catch_up_max_age_hours' => 24, 'catch_up_max_articles' => 2, 'api_keys' => ['openai' => 'sk-test-secret-key'],
    ];
}

function blogPost(array $over = []): BlogPost
{
    static $n = 0;
    $n++;

    return BlogPost::query()->create($over + ['title' => "Post number {$n}", 'slug' => "post-number-{$n}", 'content' => '<h2>One</h2><p>Text.</p><h2>Two</h2><p>More.</p>', 'status' => 'published', 'published_at' => now()->subHour()]);
}

it('opens every blog admin page', function () {
    $post = blogPost(['status' => 'review']);
    $entry = BlogGenerationSchedule::query()->create(['slot_key' => 'manual:x', 'origin' => 'manual', 'status' => S::Failed, 'generate_at' => now(), 'timezone' => 'UTC', 'options' => []]);
    $run = $entry->runs()->create(['kind' => 'article', 'status' => 'failed', 'stage' => 'seo', 'error_message' => 'Broken']);
    $this->actingAs(roleUser('super_admin'));
    foreach (['' => 'Index', '/automation' => 'Automation', '/calendar' => 'Calendar', '/calendar?month=2027-01' => 'Calendar', '/topics' => 'Topics', '/runs' => 'Runs', "/runs/{$run->id}" => 'Run', '/taxonomy' => 'Taxonomy', '/settings' => 'Settings', '/create' => 'Form', "/{$post->id}/edit" => 'Form'] as $path => $component) {
        $this->get('/admin/blog'.$path)->assertOk()->assertInertia(fn (Page $p) => $p->component('Admin/Blog/'.$component));
    }
});

it('lets only super admins change the settings and the switch', function () {
    $this->actingAs(roleUser('admin'));
    $this->get('/admin/blog/automation')->assertOk();
    $this->get('/admin/blog/settings')->assertForbidden();
    $this->put('/admin/blog/settings', blogSettingsForm())->assertForbidden();
    $this->put('/admin/blog/automation/toggle', ['enabled' => true])->assertForbidden();
    foreach (['moderator', 'user'] as $role) {
        $this->actingAs(roleUser($role))->get('/admin/blog/automation')->assertForbidden();
        $this->post('/admin/blog/generate', ['count' => 1])->assertForbidden();
    }
});

it('saves the settings, plans the calendar and never shows a key again', function () {
    $this->actingAs(roleUser('super_admin'))->put('/admin/blog/settings', blogSettingsForm())->assertSessionHasNoErrors();
    $settings = BlogAutomationSettings::current();
    expect($settings->enabled)->toBeTrue()->and($settings->publish_times)->toBe(['09:00', '17:00'])->and($settings->monthly_budget_micros)->toBe(25_500_000)->and($settings->enabled_at)->not->toBeNull();
    expect(BlogGenerationSchedule::query()->where('status', S::Planned->value)->orderBy('publish_at')->first()->publish_at->toDateTimeString())->toBe('2026-12-21 05:00:00');

    expect(app(Settings::class)->get('openai_api_key'))->toBe('sk-test-secret-key');
    foreach (['settings', 'automation', 'runs'] as $page) {
        $this->get("/admin/blog/{$page}")->assertOk()->assertDontSee('sk-test-secret-key');
    }
    expect(json_encode(DB::table('audit_logs')->get()))->not->toContain('sk-test-secret-key');

    // An empty key field keeps the saved key.
    $this->put('/admin/blog/settings', blogSettingsForm(['api_keys' => ['openai' => null]]))->assertSessionHasNoErrors();
    expect(app(Settings::class)->get('openai_api_key'))->toBe('sk-test-secret-key');

    // A new schedule replaces the untouched entries.
    $this->put('/admin/blog/settings', blogSettingsForm(['articles_per_period' => 1, 'publish_times' => ['11:30']]))->assertSessionHasNoErrors();
    expect(BlogGenerationSchedule::query()->where('status', S::Planned->value)->get()->map(fn ($s) => $s->publish_at->setTimezone('Asia/Dubai')->format('H:i'))->unique()->values()->all())->toBe(['11:30']);
});

it('refuses settings that cannot work', function () {
    $this->actingAs(roleUser('super_admin'));
    $this->put('/admin/blog/automation/toggle', ['enabled' => true])->assertSessionHasErrors('enabled');
    $this->put('/admin/blog/settings', blogSettingsForm(['api_keys' => []]))->assertSessionHasErrors('enabled');
    $this->put('/admin/blog/settings', blogSettingsForm(['publish_times' => ['09:00']]))->assertSessionHasErrors('publish_times');
    $this->put('/admin/blog/settings', blogSettingsForm(['timezone' => 'Mars/Base']))->assertSessionHasErrors('timezone');
    app(Settings::class)->set('ai_model', 'my-private-model');
    $this->put('/admin/blog/settings', blogSettingsForm())->assertSessionHasErrors('custom_input_price');
    expect(BlogAutomationSettings::current()->enabled)->toBeFalse();
});

it('generates one article or many on request and reports duplicates', function () {
    $ai = FakeBlogAi::install(['enabled' => false, 'mode' => 'manual', 'daily_article_limit' => 10]);
    $this->actingAs(roleUser('admin'));
    $this->post('/admin/blog/generate', ['topics' => 'Invoice reminders for freelancers', 'primary_keyword' => 'invoice reminders'])->assertSessionHasNoErrors()->assertRedirect('/admin/blog/automation');
    $post = BlogPost::query()->sole();
    expect($post->status)->toBe('review')->and($post->focus_keyword)->toBe('invoice reminders');

    $this->post('/admin/blog/generate', ['topics' => 'Invoice Reminders for Freelancers'])->assertSessionHasErrors('topics');
    $this->post('/admin/blog/generate', ['topics' => "Choosing helpdesk software\nLanding page copy that converts\nInvoice reminders for freelancers", 'mode' => 'immediate'])->assertSessionHasNoErrors();
    expect(BlogPost::query()->count())->toBe(3)->and(BlogPost::query()->where('status', 'published')->count())->toBe(2)->and($ai->count('outline'))->toBe(3)
        ->and(BlogGenerationSchedule::query()->where('origin', 'bulk')->count())->toBe(2);
});

it('reschedules, edits, cancels and starts calendar entries in the blog timezone', function () {
    FakeBlogAi::install(['timezone' => 'Asia/Dubai', 'enabled' => false]);
    Bus::fake();
    $this->actingAs(roleUser('admin'));
    $this->post('/admin/blog/generate', ['topics' => 'Choosing helpdesk software', 'generate_at' => '2026-12-22T02:00', 'publish_at' => '2026-12-22T09:00'])->assertSessionHasNoErrors();
    $entry = BlogGenerationSchedule::query()->sole();
    expect($entry->generate_at->toDateTimeString())->toBe('2026-12-21 22:00:00')->and($entry->status)->toBe(S::Planned);

    $url = "/admin/blog/schedules/{$entry->id}";
    $this->put($url, ['generate_at' => '2026-12-23T02:00', 'publish_at' => '2026-12-23T01:00'])->assertSessionHasErrors('publish_at');
    $this->put($url, ['generate_at' => '2026-12-23T02:00', 'publish_at' => '2026-12-23T18:00', 'title' => 'Uptime monitoring basics'])->assertSessionHasNoErrors();
    expect($entry->refresh()->publish_at->toDateTimeString())->toBe('2026-12-23 14:00:00')->and($entry->topic->title)->toBe('Uptime monitoring basics')
        ->and(BlogTopic::query()->where('title', 'Choosing helpdesk software')->value('status'))->toBe('backlog');

    $this->post("{$url}/start");
    expect($entry->refresh()->status)->toBe(S::Queued);
    Bus::assertDispatchedTimes(GenerateBlogArticleJob::class, 1);
    $this->delete($url);
    expect($entry->refresh()->status)->toBe(S::Cancelled)->and($entry->runs()->value('status'))->toBe('cancelled');
});

it('moves and withdraws a scheduled article through the calendar', function () {
    FakeBlogAi::install(['enabled' => false]);
    $this->actingAs(roleUser('admin'))->post('/admin/blog/generate', ['topics' => 'Choosing helpdesk software', 'publish_at' => '2026-12-24T09:00'])->assertSessionHasNoErrors();
    $entry = BlogGenerationSchedule::query()->sole();
    $this->put("/admin/blog/schedules/{$entry->id}", ['publish_at' => '2026-12-25T10:00'])->assertSessionHasNoErrors();
    expect($entry->post->refresh()->published_at->toDateTimeString())->toBe('2026-12-25 10:00:00')->and($entry->refresh()->publish_at->toDateTimeString())->toBe('2026-12-25 10:00:00');
    $this->delete("/admin/blog/schedules/{$entry->id}");
    expect($entry->post->refresh()->status)->toBe('review')->and($entry->refresh()->status)->toBe(S::AwaitingApproval);
});

it('creates, schedules, approves and changes posts in bulk', function () {
    $this->actingAs(roleUser('admin'));
    $form = ['title' => 'Written by hand', 'slug' => 'written-by-hand', 'content' => '<p>Hello</p>', 'status' => 'scheduled', 'category' => 'News', 'tags' => 'SaaS, Launch'];
    $this->post('/admin/blog', $form)->assertSessionHasErrors('published_at');
    $this->post('/admin/blog', $form + ['published_at' => '2026-12-21T08:00', 'cover_image_alt' => 'A rocket'])->assertSessionHasNoErrors();
    $post = BlogPost::query()->sole();
    expect($post->blogCategory->name)->toBe('News')->and($post->blogTags->pluck('name')->sort()->values()->all())->toBe(['Launch', 'SaaS'])->and($post->cover_image_alt)->toBe('A rocket');

    $drafts = [blogPost(['status' => 'draft', 'published_at' => null]), blogPost(['status' => 'review', 'published_at' => null])];
    $ids = array_column($drafts, 'id');
    $this->post('/admin/blog/bulk', ['action' => 'publish', 'ids' => $ids])->assertSessionHasNoErrors();
    expect(BlogPost::query()->published()->count())->toBe(2);
    $this->post('/admin/blog/bulk', ['action' => 'unpublish', 'ids' => $ids]);
    expect(BlogPost::query()->published()->count())->toBe(0);
    $this->post('/admin/blog/bulk', ['action' => 'delete', 'ids' => $ids]);
    expect(BlogPost::query()->count())->toBe(1);
});

it('renames categories and tags on their articles', function () {
    $post = blogPost(['category' => 'Guides', 'tags' => ['SaaS', 'Teams']]);
    $this->actingAs(roleUser('admin'));
    $category = BlogCategory::query()->sole();
    $tag = BlogTag::query()->where('name', 'SaaS')->sole();
    $this->put("/admin/blog/taxonomy/category/{$category->id}", ['name' => 'How-to', 'description' => 'Step by step'])->assertSessionHasNoErrors();
    $this->put("/admin/blog/taxonomy/tag/{$tag->id}", ['name' => 'Micro SaaS'])->assertSessionHasNoErrors();
    expect($post->refresh()->category)->toBe('How-to')->and($post->tags)->toBe(['Micro SaaS', 'Teams']);
    $this->post('/admin/blog/taxonomy/tag', ['name' => 'Teams'])->assertSessionHasErrors('name');
    $this->delete("/admin/blog/taxonomy/tag/{$tag->id}");
    $this->delete("/admin/blog/taxonomy/category/{$category->id}");
    expect($post->refresh()->category)->toBeNull()->and($post->tags)->toBe(['Teams'])->and(BlogPost::query()->count())->toBe(1);
});

it('shows the public blog with filters, related articles and complete metadata', function () {
    $post = blogPost(['title' => 'Main article', 'slug' => 'main-article', 'category' => 'Guides', 'tags' => ['SaaS'], 'cover_image_url' => '/media/blog/a.png', 'cover_image_alt' => 'A chart', 'meta_description' => 'All about it.', 'faq_schema' => [['question' => 'Why?', 'answer' => 'Because.']]]);
    $sameTag = blogPost(['tags' => ['SaaS'], 'published_at' => now()->subDays(9)]);
    blogPost(['category' => 'News']);
    blogPost(['title' => 'Hidden draft', 'status' => 'draft']);

    $this->get('/blog?tag=saas')->assertOk()->assertInertia(fn (Page $p) => $p->has('posts.data', 2)->where('filters.tag_name', 'SaaS'));
    $this->get('/blog?category=News')->assertOk()->assertInertia(fn (Page $p) => $p->has('posts.data', 1));
    $this->get('/blog?q=main')->assertOk()->assertInertia(fn (Page $p) => $p->has('posts.data', 1));
    $this->get('/blog')->assertOk()->assertDontSee('Hidden draft');

    $this->withHeader('User-Agent', 'Mozilla/5.0 Firefox/140')->get('/blog/main-article')->assertOk()
        ->assertInertia(fn (Page $p) => $p->where('related.0.id', $sameTag->id)->where('post.tags.0.slug', 'saas')->where('post.cover_image_alt', 'A chart'))
        ->assertSee('"@type":"FAQPage"', false)->assertSee('BlogPosting', false)->assertSee(url('/media/blog/a.png'), false)->assertSee('rel="canonical"', false)->assertSee('og:title', false);
});

it('counts visitors, not bots or staff, and leaves the modification date alone', function () {
    $post = blogPost();
    $modified = $post->updated_at->toDateTimeString();
    $this->travel(2)->hours();
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get("/blog/{$post->slug}")->assertOk();
    $this->withHeader('User-Agent', 'Mozilla/5.0 Firefox/140')->get("/blog/{$post->slug}")->assertOk();
    $this->withHeader('User-Agent', 'Mozilla/5.0 Firefox/140')->get("/blog/{$post->slug}")->assertOk();
    $this->actingAs(roleUser('admin'))->withHeader('User-Agent', 'Mozilla/5.0 Firefox/140')->get("/blog/{$post->slug}")->assertOk();
    expect($post->refresh()->views_count)->toBe(2)->and($post->updated_at->toDateTimeString())->toBe($modified)->and((int) DB::table('blog_post_daily_views')->sum('views'))->toBe(2);
});

it('previews unpublished articles for staff only, never for search engines', function () {
    $post = blogPost(['status' => 'review', 'published_at' => null]);
    $this->get("/blog/{$post->slug}")->assertNotFound();
    $this->actingAs(roleUser('admin'))->get("/blog/{$post->slug}")->assertOk()->assertSee('noindex', false);
});
