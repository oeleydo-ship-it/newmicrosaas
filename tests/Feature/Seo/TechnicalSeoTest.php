<?php

use App\Domain\Catalog\Actions\ManageCategory;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Discovery\Jobs\SitemapGenerator;
use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Domain\Forum\Services\TrendingThreads;
use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    TrendingThreads::forget();
    Cache::forget('forum:topics:v1');
});

function seoAuthor(string $username = 'maker_jo'): User
{
    $u = User::factory()->create(['email_verified_at' => now()]);
    app(ProvisionNewUser::class)->profileFor($u);
    $u->profile->forceFill(['username' => $username, 'display_name' => 'Jo Maker', 'is_public' => true])->save();

    return $u->fresh('profile');
}

function seoThread(User $author, array $attrs = []): ForumPost
{
    $title = $attrs['title'] ?? 'How do you price a micro SaaS for agencies';

    return ForumPost::create(array_merge([
        'topic_id' => ForumTopic::where('slug', 'general')->firstOrFail()->id,
        'user_id' => $author->id,
        'title' => $title,
        'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
        'body' => '<p>We are testing seat based and usage based pricing for an agency tool. What worked for you?</p>',
        'score' => 3,
    ], $attrs));
}

/** JSON-LD blocks printed in the server HTML, keyed by @type. */
function ldBlocks(string $html): array
{
    preg_match_all('#<script inertia="ld-\d+" type="application/ld\+json">(.*?)</script>#s', $html, $m);
    $out = [];
    foreach ($m[1] as $json) {
        $data = json_decode($json, true);
        $out[$data['@type']] = $data;
    }

    return $out;
}

it('prints thread meta, a clean canonical, DiscussionForumPosting and breadcrumbs in the server HTML', function () {
    $author = seoAuthor();
    $post = seoThread($author, ['comments_count' => 2]);
    $replier = seoAuthor('replier');
    ForumComment::create(['post_id' => $post->id, 'user_id' => $replier->id, 'body' => '<p>Seats worked better for us.</p>', 'score' => 5]);
    ForumComment::create(['post_id' => $post->id, 'user_id' => $replier->id, 'body' => 'Hidden reply', 'score' => 9, 'hidden_at' => now()]);

    $html = $this->get("/forum/{$post->slug}?utm_source=newsletter&comments=new")->assertOk()->getContent();

    expect($html)
        ->toContain('<title inertia>How do you price a micro SaaS for agencies')
        ->toContain('<link inertia="canonical" rel="canonical" href="'.url("/forum/{$post->slug}").'">')
        ->toContain('<meta inertia="robots" name="robots" content="index, follow">')
        ->toContain('<meta inertia="og:type" property="og:type" content="article">')
        ->toContain('name="description" content="We are testing seat based and usage based pricing');

    $ld = ldBlocks($html);
    $posting = $ld['DiscussionForumPosting'];
    expect($posting['headline'])->toBe($post->title)
        ->and($posting['author'])->toBe(['@type' => 'Person', 'name' => 'Jo Maker', 'url' => url('/u/maker_jo')])
        ->and($posting['datePublished'])->not->toBeEmpty()
        ->and($posting['interactionStatistic'][0])->toMatchArray(['interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => 2])
        ->and($posting['interactionStatistic'][1])->toMatchArray(['interactionType' => 'https://schema.org/LikeAction', 'userInteractionCount' => 3])
        ->and($posting['comment'])->toHaveCount(1) // hidden replies never appear
        ->and($posting['comment'][0]['text'])->toBe('Seats worked better for us.');

    expect(array_column($ld['BreadcrumbList']['itemListElement'], 'name'))->toBe(['Home', 'Community', 'General', $post->title])
        // Organization/WebSite belong to the homepage only.
        ->and($html)->not->toContain('"@type":"Organization"');
});

it('sends the same resolved meta on Inertia navigation, but not on partial reloads', function () {
    $post = seoThread(seoAuthor());
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];

    $this->withHeaders($headers)->get("/forum/{$post->slug}?ref=x")->assertOk()
        ->assertJsonPath('props.seo_meta.canonical', url("/forum/{$post->slug}"))
        ->assertJsonPath('props.seo_meta.robots', 'index, follow')
        ->assertJsonPath('props.seo_meta.json_ld.0.@type', 'DiscussionForumPosting');

    $partial = $this->withHeaders($headers + ['X-Inertia-Partial-Component' => 'Forum/Show', 'X-Inertia-Partial-Data' => 'comments'])
        ->get("/forum/{$post->slug}")->assertOk()->json();
    expect($partial['props'])->not->toHaveKey('seo_meta');
});

it('noindexes thin threads and keeps them out of the sitemap', function () {
    $thin = seoThread(seoAuthor(), ['title' => 'hi', 'body' => 'ok?']);

    $this->get("/forum/{$thin->slug}")->assertOk()
        ->assertSee('<meta inertia="robots" name="robots" content="noindex, follow">', false);
});

it('links related threads in the same topic, the topic hub and the author\'s published products', function () {
    $author = seoAuthor();
    $post = seoThread($author);
    $sibling = seoThread(seoAuthor('other'), ['title' => 'Annual or monthly billing for small teams']);
    $hidden = seoThread($author, ['title' => 'Removed thread about billing', 'hidden_at' => now()]);
    $elsewhere = seoThread($author, ['title' => 'Showing off my launch', 'topic_id' => ForumTopic::where('slug', 'show-and-tell')->value('id')]);
    $live = Product::factory()->published()->create(['name' => 'Agency Billing', 'owner_id' => $author->id]);
    Product::factory()->create(['name' => 'Secret Draft', 'owner_id' => $author->id]);

    $this->get("/forum/{$post->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Forum/Show')
        ->where('related.threads', fn ($threads) => collect($threads)->pluck('href')->all() === ["/forum/{$sibling->slug}"])
        ->where('related.hubs.0', ['label' => 'All General discussions', 'href' => '/forum/t/general'])
        ->where('related.author.username', 'maker_jo')
        ->where('related.author.products', fn ($products) => collect($products)->pluck('href')->all() === ["/products/{$live->slug}"])
        ->where('seo.breadcrumbs.2', ['name' => 'General', 'url' => '/forum/t/general']));
});

it('noindexes empty topics, forum searches and pages past 10, with canonicals that drop sort and tracking', function () {
    seoThread(seoAuthor());
    $emptyTopic = ForumTopic::where('slug', 'help')->firstOrFail();

    $this->get('/forum/t/general?sort=new&utm_campaign=x')->assertOk()
        ->assertSee('<link inertia="canonical" rel="canonical" href="'.url('/forum/t/general').'">', false)
        ->assertSee('<meta inertia="robots" name="robots" content="index, follow">', false)
        ->assertSee('<title inertia>General discussions', false);

    $this->get("/forum/t/{$emptyTopic->slug}")->assertSee('content="noindex, follow"', false);
    $this->get('/forum?q=pricing')->assertSee('content="noindex, follow"', false);
    $this->get('/forum?page=11')->assertSee('content="noindex, follow"', false)
        ->assertSee('<link inertia="canonical" rel="canonical" href="'.url('/forum?page=11').'">', false);
});

it('noindexes thin and private profiles and links a founder\'s published listings', function () {
    $empty = seoAuthor('quiet_one');
    $this->get('/u/quiet_one')->assertOk()->assertSee('content="noindex, follow"', false);

    $founder = seoAuthor('founder_fi');
    $product = Product::factory()->published()->create(['name' => 'Fi Notes', 'submitted_by' => $founder->id]);
    Product::factory()->create(['name' => 'Fi Draft', 'owner_id' => $founder->id]);

    $this->get('/u/founder_fi')->assertOk()
        ->assertSee('<meta inertia="robots" name="robots" content="index, follow">', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('products', fn ($products) => collect($products)->pluck('href')->all() === ["/products/{$product->slug}"]));

    $founder->profile->forceFill(['is_public' => false])->save();
    $this->get('/u/founder_fi')->assertSee('content="noindex, follow"', false);
});

it('outputs Organization and WebSite with SearchAction on the homepage', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('"@type":"Organization"')
        ->toContain('"@type":"WebSite"')
        ->toContain('"@type":"SearchAction"')
        ->toContain('search?q={search_term_string}');
});

it('robots.txt blocks private areas and the API, leaves search crawlable for its noindex, and declares the sitemap', function () {
    $body = $this->get('/robots.txt')->assertOk()->getContent();

    expect($body)->toContain("User-agent: *\nAllow: /")
        ->toContain('Disallow: /admin')
        ->toContain('Disallow: /login')
        ->toContain('Disallow: /register')
        ->toContain('Disallow: /api')
        ->not->toContain('Disallow: /search')
        ->toContain('Sitemap: '.url('/sitemap.xml'));
});

it('lists topic hubs and indexable threads with lastmod, changefreq and priority, skipping locked, hidden and thin ones', function () {
    $author = seoAuthor();
    $good = seoThread($author);
    $locked = seoThread($author, ['title' => 'Locked thread about pricing models', 'is_locked' => true]);
    $hidden = seoThread($author, ['title' => 'Spam thread that was removed', 'hidden_at' => now()]);
    $thin = seoThread($author, ['title' => 'hey', 'body' => 'yo']);

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('/sitemaps/forumtopics-1.xml', false)
        ->assertSee('/sitemaps/forum-1.xml', false);

    $forum = $this->get('/sitemaps/forum-1.xml')->assertOk()->getContent();
    expect($forum)->toContain(url("/forum/{$good->slug}"))
        ->not->toContain($locked->slug)
        ->not->toContain($hidden->slug)
        ->not->toContain($thin->slug)
        ->toMatch('#<url><loc>[^<]+</loc><lastmod>[^<]+</lastmod><changefreq>daily</changefreq><priority>0\.6</priority></url>#');

    $topics = $this->get('/sitemaps/forumtopics-1.xml')->assertOk()->getContent();
    expect($topics)->toContain(url('/forum/t/general'))->not->toContain('/forum/t/help');

    $static = $this->get('/sitemaps/static-1.xml')->assertOk()->getContent();
    expect($static)->toContain('<loc>'.rtrim(url('/'), '/').'/</loc>')
        ->toContain('<priority>1.0</priority>')
        ->toContain(url('/forum'))
        ->not->toContain(url('/submit'));
});

it('rebuilds the sitemap when a thread is published and after six hours', function () {
    $author = seoAuthor();
    seoThread($author);
    $this->get('/sitemap.xml')->assertOk();

    $new = seoThread($author, ['title' => 'Brand new thread about churn and retention']);
    expect(SitemapGenerator::needsRegeneration())->toBeTrue();
    expect($this->get('/sitemaps/forum-1.xml')->getContent())->toContain($new->slug);
    expect(SitemapGenerator::needsRegeneration())->toBeFalse();

    Carbon::setTestNow(now()->addHours(6)->addMinute());
    expect(SitemapGenerator::needsRegeneration())->toBeTrue();
    Carbon::setTestNow();
});

it('offers a hook for future sections such as idea pages', function () {
    SitemapGenerator::registerSource('ideas', fn () => [['loc' => url('/ideas/ai-invoice-chaser'), 'changefreq' => 'weekly', 'priority' => 0.5]]);

    $this->get('/sitemap.xml')->assertSee('/sitemaps/ideas-1.xml', false);
    expect($this->get('/sitemaps/ideas-1.xml')->assertOk()->getContent())->toContain('/ideas/ai-invoice-chaser');
});

it('301s old topic and category URLs after a slug change', function () {
    $admin = roleUser('admin');
    $topic = ForumTopic::where('slug', 'general')->firstOrFail();

    $this->actingAs($admin)->put("/admin/forum/topics/{$topic->id}", ['name' => 'General', 'slug' => 'general-chat', 'sort_order' => 0])
        ->assertSessionHasNoErrors();
    auth()->logout();
    $this->get('/forum/t/general')->assertStatus(301)->assertRedirect('/forum/t/general-chat');

    $category = Category::factory()->create(['name' => 'Notes', 'slug' => 'notes']);
    app(ManageCategory::class)->update($admin, $category, ['name' => 'Notes', 'slug' => 'note-taking']);
    $this->get('/categories/notes')->assertStatus(301)->assertRedirect('/categories/note-taking');
});
