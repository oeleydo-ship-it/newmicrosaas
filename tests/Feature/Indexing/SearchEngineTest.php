<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Models\PlatformSetting;
use App\Domain\Admin\Services\Settings;
use App\Domain\Catalog\Actions\CreateProduct;
use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Actions\SuspendProduct;
use App\Domain\Catalog\Actions\UpdateProduct;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Automation\BlogPublisher;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Discovery\Jobs\SitemapGenerator;
use App\Domain\Forum\Models\ForumAutomationSettings;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Domain\Indexing\Jobs\SendSearchSubmissions;
use App\Domain\Indexing\Models\SearchSubmission;
use App\Domain\Indexing\Services\IndexingSettings;
use App\Domain\Submission\Actions\ApproveSubmission;
use App\Domain\Submission\Enums\SubmissionStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\FakeBlogAi;

const SITE = 'https://directory.test';
const LONG_BODY = 'A question that is long enough to be worth reading, about how founders set their first prices.';

beforeEach(function () {
    $this->travelTo('2026-12-20 08:00:00');
    Http::preventStrayRequests();
    config(['indexing.external' => true, 'app.url' => SITE]);
});

function indexingOn(array $switches = []): IndexingSettings
{
    $settings = app(IndexingSettings::class);
    foreach ($switches + ['enabled' => true, 'indexnow_enabled' => true] as $switch => $on) {
        $settings->set($switch, $on);
    }
    $settings->newIndexNowKey();

    return $settings;
}

function googleKey(): string
{
    static $pem = null;
    if ($pem === null) {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);
    }

    return $pem;
}

function googleOn(): void
{
    $settings = indexingOn(['indexnow_enabled' => false, 'google_enabled' => true]);
    $settings->setGoogleCredentials(['client_email' => 'bot@project.iam.gserviceaccount.com', 'private_key' => googleKey()]);
    $settings->setGoogleProperty('sc-domain:directory.test');
}

function article(array $over = []): BlogPost
{
    return BlogPost::query()->create($over + ['title' => 'Pricing guide', 'slug' => 'pricing-guide', 'content' => '<p>Text</p>', 'status' => 'published', 'published_at' => now()]);
}

function thread(array $over = []): ForumPost
{
    $topic = ForumTopic::query()->firstOrCreate(['slug' => 'general'], ['name' => 'General']);

    return ForumPost::query()->create($over + ['topic_id' => $topic->id, 'user_id' => roleUser('user')->id, 'title' => 'First prices', 'slug' => 'first-prices', 'body' => LONG_BODY]);
}

/** @return array<string, string> path => event of everything waiting for Bing */
function waiting(): array
{
    return SearchSubmission::query()->pending()->where('engine', 'indexnow')->orderBy('id')->get()->mapWithKeys(fn ($s) => [str_replace(SITE, '', $s->url) => $s->event])->all();
}

function sendDue(): void
{
    SendSearchSubmissions::dispatchSync();
}

// ---- Publishing paths ----

it('announces a post created in the admin', function () {
    indexingOn();
    $admin = roleUser('admin');
    $form = ['title' => 'Hello world', 'slug' => 'hello-world', 'content' => 'Some text for the article.'];
    $this->actingAs($admin)->post('/admin/blog', ['status' => 'draft', 'slug' => 'a-draft'] + $form)->assertSessionHasNoErrors();
    $this->actingAs($admin)->post('/admin/blog', ['status' => 'published', 'noindex' => true, 'slug' => 'private-page'] + $form)->assertSessionHasNoErrors();
    expect(waiting())->toBe([]);

    $this->actingAs($admin)->post('/admin/blog', ['status' => 'published'] + $form)->assertSessionHasNoErrors();
    expect(waiting())->toBe(['/blog/hello-world' => 'published']);
});

it('announces a scheduled or AI-written post only when it goes out', function () {
    indexingOn();
    $post = article(['status' => 'scheduled', 'published_at' => now()->addHour(), 'is_ai_generated' => true]);
    app(BlogPublisher::class)->dispatchDue();
    expect(waiting())->toBe([]);

    $this->travel(61)->minutes();
    app(BlogPublisher::class)->dispatchDue();
    expect($post->refresh()->status)->toBe('published')->and(waiting())->toBe(['/blog/pricing-guide' => 'published']);
});

it('announces products made by an admin, but no drafts', function () {
    indexingOn();
    $create = app(CreateProduct::class);
    $create->handle(roleUser('admin'), ['name' => 'Draft', 'slug' => 'draft-one', 'status' => 'draft']);
    expect(waiting())->toBe([]);
    $create->handle(roleUser('admin'), ['name' => 'Live', 'slug' => 'live-one', 'status' => 'published', 'features' => [['title' => 'Fast']]]);
    expect(waiting())->toBe(['/products/live-one' => 'published']);
});

it('announces an approved submission and its launch thread', function () {
    indexingOn();
    $user = roleUser('user');
    $submission = readySubmission($user, ['status' => SubmissionStatus::Submitted]);
    $product = Product::factory()->status(ProductStatus::Pending)->create(['slug' => 'acme-notes', 'submitted_by' => $user->id]);
    $submission->forceFill(['product_id' => $product->id])->save();
    expect(waiting())->toBe([]);

    app(ApproveSubmission::class)->handle(roleUser('admin'), $submission->refresh());
    $thread = ForumPost::query()->where('product_id', $product->id)->sole();
    expect(waiting())->toEqualCanonicalizing(['/products/acme-notes' => 'published', "/forum/{$thread->slug}" => 'published']);
});

it('announces threads written by members, but not hidden or thin ones', function () {
    indexingOn();
    thread(['slug' => 'spam', 'hidden_at' => now()]);
    $thin = thread(['slug' => 'thin', 'body' => 'yo']);
    expect(waiting())->toBe([]);
    thread();
    expect(waiting())->toBe(['/forum/first-prices' => 'published']);

    // The first reply gives a thin thread enough substance to be indexed.
    $this->actingAs(roleUser('user'))->post("/forum/{$thin->slug}/comments", ['body' => 'A helpful reply'])->assertSessionHasNoErrors();
    expect(waiting())->toBe(['/forum/first-prices' => 'published', '/forum/thin' => 'published']);
});

it('announces automatic AI threads', function () {
    FakeBlogAi::install(['enabled' => false]);
    ForumAutomationSettings::current()->update(['news_enabled' => false, 'timezone' => 'UTC']);
    indexingOn();
    $owner = roleUser('super_admin');
    app(GenerationRuns::class)->startForumThread($owner, $owner);
    expect(waiting())->toBe(['/forum/'.ForumPost::query()->where('is_automated', true)->sole()->slug => 'published']);
});

// ---- Changes and removals ----

it('announces real changes, not votes, views, pins or activity', function () {
    indexingOn(['enabled' => false]);
    $post = article();
    $product = Product::factory()->published()->create(['slug' => 'live']);
    $thread = thread();
    indexingOn();

    $post->update(['views_count' => 5, 'seo_score' => 80, 'is_featured' => true]);
    $product->update(['votes_count' => 9, 'is_featured' => true, 'last_activity_at' => now()]);
    $thread->increment('score');
    $thread->update(['is_pinned' => true, 'is_locked' => true]);
    expect(waiting())->toBe([]);

    $post->update(['content' => '<p>New text</p>']);
    $product->update(['tagline' => 'Another line']);
    $thread->update(['body' => LONG_BODY.' And more.']);
    expect(waiting())->toBe(['/blog/pricing-guide' => 'updated', '/products/live' => 'updated', '/forum/first-prices' => 'updated']);
});

it('announces a changed feature list once', function () {
    indexingOn(['enabled' => false]);
    $product = Product::factory()->published()->create(['slug' => 'live']);
    indexingOn();
    app(UpdateProduct::class)->handle(roleUser('admin'), $product, ['features' => [['title' => 'One'], ['title' => 'Two']]]);
    expect(waiting())->toBe(['/products/live' => 'updated']);
});

it('announces removals and both addresses of a moved page', function () {
    indexingOn(['enabled' => false]);
    $post = article();
    $moved = article(['slug' => 'old-name']);
    $suspended = Product::factory()->published()->create(['slug' => 'suspended']);
    [$keep, $drop] = [Product::factory()->published()->create(['slug' => 'keep']), Product::factory()->published()->create(['slug' => 'drop'])];
    $hidden = thread();
    indexingOn();

    $post->delete();
    $moved->update(['slug' => 'new-name']);
    app(SuspendProduct::class)->handle(roleUser('admin'), $suspended, 'Spam');
    app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop);
    $hidden->forceFill(['hidden_at' => now()])->save();
    expect(waiting())->toBe([
        '/blog/pricing-guide' => 'removed', '/blog/old-name' => 'removed', '/blog/new-name' => 'published',
        '/products/suspended' => 'removed', '/products/drop' => 'removed', '/forum/first-prices' => 'removed',
    ]);

    // Deleting for good what was already gone is no news.
    SearchSubmission::query()->delete();
    $post->forceDelete();
    expect(waiting())->toBe([]);
});

it('does not send a page that was taken offline before its turn', function () {
    Http::fake();
    indexingOn();
    $post = article();
    $post->update(['status' => 'draft']);
    $quiet = article(['slug' => 'quiet']);
    BlogPost::query()->whereKey($quiet->id)->update(['noindex' => true]); // changed behind the model's back
    sendDue();
    Http::assertNothingSent();
    expect(SearchSubmission::query()->pluck('status')->all())->toBe(['skipped', 'skipped']);
});

// ---- Switches ----

it('records nothing while switched off, for a type that is off, or outside production', function () {
    article(['slug' => 'before-setup']);
    indexingOn(['enabled' => false]);
    article(['slug' => 'off']);
    indexingOn(['blog' => false]);
    article(['slug' => 'type-off']);
    indexingOn(['blog' => true]);
    config(['indexing.external' => false]);
    article(['slug' => 'not-live']);
    config(['indexing.external' => true, 'app.url' => 'http://localhost:8000']);
    article(['slug' => 'localhost']);
    config(['app.url' => SITE]);
    app(Settings::class)->set('forum_enabled', false);
    thread();
    expect(SearchSubmission::query()->count())->toBe(0);
});

it('makes no calls by default in tests and local copies', function () {
    expect((require config_path('indexing.php'))['external'])->toBeFalse();
});

it('drops waiting pages when it is switched off', function () {
    Http::fake();
    indexingOn();
    article();
    app(IndexingSettings::class)->set('enabled', false);
    sendDue();
    Http::assertNothingSent();
    expect(SearchSubmission::query()->sole()->status)->toBe('skipped');
});

// ---- Sending ----

it('sends one batch to IndexNow with the key and its file', function () {
    Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);
    $key = indexingOn()->indexNowKey();
    article();
    article(['slug' => 'second']);
    thread();

    $event = collect(app(Schedule::class)->events())->firstWhere('description', 'indexing:send');
    $event->run(app());

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.indexnow.org/indexnow' && $r->data() === [
        'host' => 'directory.test', 'key' => $key, 'keyLocation' => SITE."/{$key}.txt",
        'urlList' => [SITE.'/blog/pricing-guide', SITE.'/blog/second', SITE.'/forum/first-prices'],
    ]);
    expect(SearchSubmission::query()->where('status', 'submitted')->where('http_status', 200)->count())->toBe(3);
    $this->get("/{$key}.txt")->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')->assertContent($key);
    $this->get('/'.str_repeat('a', 32).'.txt')->assertNotFound();
});

it('sends a page that keeps changing once, and then not again for ten minutes', function () {
    Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);
    indexingOn();
    $post = article();
    foreach (range(1, 3) as $i) {
        $post->update(['content' => "<p>Edit {$i}</p>"]);
    }
    expect(SearchSubmission::query()->count())->toBe(1);
    sendDue();
    $post->update(['content' => '<p>Edit 4</p>']);
    sendDue();
    Http::assertSentCount(1);

    $this->travel(11)->minutes();
    sendDue();
    Http::assertSentCount(2);
});

it('only counts changes that were committed', function () {
    indexingOn();
    try {
        DB::transaction(function () {
            article();
            throw new RuntimeException('no');
        });
    } catch (RuntimeException) {
    }
    DB::transaction(function () {
        article(['slug' => 'kept']);
        expect(SearchSubmission::query()->count())->toBe(0);
    });
    expect(waiting())->toBe(['/blog/kept' => 'published']);
});

it('retries temporary failures with growing pauses and then gives up', function () {
    Http::fake(['api.indexnow.org/*' => Http::sequence()->push('', 429, ['Retry-After' => '600'])->pushFailedConnection()->whenEmpty(Http::response('', 503))]);
    indexingOn();
    article();
    sendDue();
    $row = SearchSubmission::query()->sole();
    expect($row->status)->toBe('pending')->and($row->attempts)->toBe(1)->and($row->http_status)->toBe(429)->and($row->next_attempt_at->toDateTimeString())->toBe('2026-12-20 08:10:00');
    sendDue();
    Http::assertSentCount(1);

    $this->travelTo($row->next_attempt_at);
    sendDue();
    expect($row->refresh()->message)->toContain('could not be reached')->and($row->next_attempt_at->toDateTimeString())->toBe('2026-12-20 08:15:00');
    for ($i = 0; $i < 4; $i++) {
        $this->travelTo($row->next_attempt_at);
        sendDue();
        $row->refresh();
    }
    expect($row->status)->toBe('failed')->and($row->attempts)->toBe(6)->and($row->http_status)->toBe(503);
});

it('does not repeat a request that was refused', function () {
    Http::fake(['api.indexnow.org/*' => Http::response('', 403)]);
    indexingOn();
    article();
    sendDue();
    expect(SearchSubmission::query()->sole())->status->toBe('failed')->message->toContain('key');
});

it('never lets a problem in here stop a publication', function () {
    indexingOn();
    Schema::drop('search_submissions');
    expect(article()->exists)->toBeTrue()->and(thread()->exists)->toBeTrue();
});

// ---- Google ----

it('submits the sitemap to Google with a signed login, at most once an hour', function () {
    Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]), 'www.googleapis.com/*' => Http::response('', 204)]);
    googleOn();
    article();
    article(['slug' => 'second']);
    expect(SearchSubmission::query()->count())->toBe(1);
    sendDue();

    Http::assertSentCount(2);
    Http::assertSent(function (Request $r) {
        if ($r->url() !== 'https://oauth2.googleapis.com/token') {
            return false;
        }
        [$head, $claims, $signature] = explode('.', $r['assertion']);
        $decode = fn ($v) => base64_decode(strtr($v, '-_', '+/'));
        $public = openssl_pkey_get_details(openssl_pkey_get_private(googleKey()))['key'];
        $c = json_decode($decode($claims), true);

        return openssl_verify("{$head}.{$claims}", $decode($signature), $public, OPENSSL_ALGO_SHA256) === 1
            && $c['iss'] === 'bot@project.iam.gserviceaccount.com' && $c['scope'] === 'https://www.googleapis.com/auth/webmasters' && $c['aud'] === $r->url();
    });
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->body() === '' && $r->hasHeader('Authorization', 'Bearer tok')
        && $r->url() === 'https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Adirectory.test/sitemaps/https%3A%2F%2Fdirectory.test%2Fsitemap.xml');
    expect(SearchSubmission::query()->sole())->status->toBe('submitted')->url->toBe(SITE.'/sitemap.xml');

    article(['slug' => 'third']);
    sendDue();
    Http::assertSentCount(2);
    $this->travel(61)->minutes();
    sendDue();
    Http::assertSentCount(4);
});

it('explains a refusal by Google and still reaches Bing', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
        'www.googleapis.com/*' => Http::response(['error' => ['message' => 'User does not have sufficient permission', 'errors' => [['reason' => 'forbidden']]]], 403),
        'api.indexnow.org/*' => Http::response('', 202),
    ]);
    googleOn();
    app(IndexingSettings::class)->set('indexnow_enabled', true);
    article();
    sendDue();
    expect(SearchSubmission::query()->where('engine', 'google')->sole())->status->toBe('failed')->message->toContain('sufficient permission')
        ->and(SearchSubmission::query()->where('engine', 'indexnow')->sole())->status->toBe('submitted')->message->toContain('still checking');
});

it('dates the sitemap by real changes only', function () {
    $product = Product::factory()->published()->create(['slug' => 'live']);
    $thread = thread();
    $this->travel(2)->days();
    $product->update(['votes_count' => 5]);
    $thread->increment('score');
    (new SitemapGenerator)->handle();
    expect($this->get('/sitemaps/products-1.xml')->getContent())->toContain('<lastmod>2026-12-20T08:00:00+00:00</lastmod>')
        ->and($this->get('/sitemaps/forum-1.xml')->getContent())->toContain('<lastmod>2026-12-20T08:00:00+00:00</lastmod>')
        ->and($this->get('/sitemap.xml')->getContent())->toContain('products-1.xml</loc><lastmod>2026-12-20T08:00:00+00:00</lastmod>')
        ->and($this->get('/sitemaps/static-1.xml')->getContent())->not->toContain('<lastmod>');

    $this->travel(1)->minutes();
    $product->update(['description' => 'Rewritten']);
    expect(SitemapGenerator::needsRegeneration())->toBeTrue();
    $this->get('/sitemap.xml');
    expect($this->get('/sitemaps/products-1.xml')->getContent())->toContain('<lastmod>2026-12-22T08:01:00+00:00</lastmod>');
});

// ---- Admin page ----

it('is for super admins only', function (string $role) {
    $this->actingAs(roleUser($role));
    $this->get('/admin/search-engines')->assertForbidden();
    $this->put('/admin/search-engines', [])->assertForbidden();
    $this->post('/admin/search-engines/submit', ['scope' => 'all'])->assertForbidden();
    $this->get('/admin/search-engines/key-file')->assertForbidden();
    $this->post('/admin/search-engines/key')->assertForbidden();
    $this->delete('/admin/search-engines/google')->assertForbidden();
})->with(['user', 'moderator', 'admin']);

it('stores keys encrypted and never shows them again', function () {
    $this->actingAs(roleUser('super_admin'));
    $json = json_encode(['type' => 'service_account', 'client_email' => 'bot@project.iam.gserviceaccount.com', 'private_key' => googleKey(), 'token_uri' => 'https://evil.test/']);
    $form = ['enabled' => true, 'indexnow_enabled' => true, 'google_enabled' => true, 'blog' => true, 'products' => true, 'forum' => false, 'google_property' => 'https://directory.test', 'google_credentials' => $json];
    $this->put('/admin/search-engines', $form)->assertSessionHasNoErrors();

    $settings = app()->make(IndexingSettings::class);
    expect($settings->googleCredentials())->toBe(['client_email' => 'bot@project.iam.gserviceaccount.com', 'private_key' => googleKey()])
        ->and($settings->googleProperty())->toBe('https://directory.test/')->and($settings->on('forum'))->toBeFalse()->and($settings->indexNowKey())->toMatch('/^[a-f0-9]{32}$/');
    foreach (['indexing_google_credentials', 'indexing_indexnow_key'] as $name) {
        $row = PlatformSetting::query()->where('key', $name)->sole();
        expect($row->is_secret)->toBeTrue()->and($row->value)->not->toContain('PRIVATE KEY')->not->toContain($settings->indexNowKey());
    }

    $page = $this->get('/admin/search-engines')->assertOk()->assertInertia(fn (Page $p) => $p->component('Admin/SearchEngines')->where('setup.google_key_set', true)->where('setup.indexnow_key_set', true)->where('settings.google_property', 'https://directory.test/'));
    expect($page->getContent())->not->toContain('PRIVATE KEY')->not->toContain($settings->indexNowKey());
    expect(AuditLog::query()->where('action', 'search_engines.settings')->sole()->meta)->not->toBeNull()
        ->and(json_encode(AuditLog::query()->pluck('meta')))->not->toContain('PRIVATE KEY');

    // Saving again without a key keeps the stored one.
    $this->put('/admin/search-engines', ['google_credentials' => ''] + $form)->assertSessionHasNoErrors();
    expect(app()->make(IndexingSettings::class)->googleCredentials())->not->toBeNull();
    $this->delete('/admin/search-engines/google');
    expect(app()->make(IndexingSettings::class)->googleCredentials())->toBeNull()->and(app()->make(IndexingSettings::class)->on('google_enabled'))->toBeFalse();
});

it('refuses keys and properties that cannot work', function (array $input, string $field) {
    $base = ['enabled' => true, 'indexnow_enabled' => false, 'google_enabled' => true, 'blog' => true, 'products' => true, 'forum' => true];
    $this->actingAs(roleUser('super_admin'))->put('/admin/search-engines', $input + $base)->assertSessionHasErrors($field);
    expect(app(IndexingSettings::class)->on('enabled'))->toBeFalse()->and(session()->getOldInput('google_credentials'))->toBeNull();
})->with([
    'nothing' => [[], 'google_credentials'],
    'not json' => [['google_credentials' => 'abc'], 'google_credentials'],
    'broken key' => [['google_credentials' => '{"type":"service_account","client_email":"a@b.test","private_key":"x"}'], 'google_credentials'],
    'another site' => [['google_property' => 'sc-domain:other.test'], 'google_property'],
    'no host' => [['google_property' => 'https://'], 'google_property'],
]);

it('submits by hand, even with automatic submission off', function () {
    Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);
    indexingOn(['enabled' => false]);
    $old = article(['slug' => 'old']);
    BlogPost::query()->whereKey($old->id)->update(['content_updated_at' => now()->subMonth()]);
    article(['slug' => 'new']);
    article(['slug' => 'draft', 'status' => 'draft']);
    $boss = roleUser('super_admin');
    $sent = fn () => collect(Http::recorded())->map(fn ($pair) => array_map(fn ($u) => str_replace(SITE, '', $u), $pair[0]['urlList']))->all();

    $this->actingAs($boss)->post('/admin/search-engines/submit', ['scope' => 'recent'])->assertSessionHasNoErrors();
    expect($sent())->toBe([['/blog/new']]);
    $this->post('/admin/search-engines/submit', ['scope' => 'all'])->assertSessionHasNoErrors();
    expect($sent()[1])->toEqualCanonicalizing(['/blog/new', '/blog/old']);
    $this->post('/admin/search-engines/submit', ['scope' => 'url', 'url' => SITE.'/blog/old'])->assertSessionHasNoErrors();
    expect($sent()[2])->toBe(['/blog/old'])->and(SearchSubmission::query()->latest('id')->first()->requested_by)->toBe($boss->id);

    foreach (['/blog/draft', '/admin', '/blog/none'] as $path) {
        $this->post('/admin/search-engines/submit', ['scope' => 'url', 'url' => SITE.$path])->assertSessionHasErrors('url');
    }
    $this->post('/admin/search-engines/submit', ['scope' => 'url', 'url' => 'https://other.test/blog/new'])->assertSessionHasErrors('url');
    config(['indexing.external' => false]);
    $this->post('/admin/search-engines/submit', ['scope' => 'all'])->assertSessionHasErrors('scope');
});
