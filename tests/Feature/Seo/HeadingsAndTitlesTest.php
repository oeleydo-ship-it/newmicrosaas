<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\Page;
use App\Domain\Discovery\Models\ProductCollection;
use App\Domain\Forum\Actions\EnsureLaunchForumThread;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Domain\Launch\Actions\ScheduleLaunch;
use App\Domain\Launch\Services\LaunchSettings;
use App\Models\User;
use App\Support\Seo\PageTitle;
use Illuminate\Support\Facades\Cache;

/*
| What a crawler that runs no JavaScript receives while the Node renderer is off or down: one real heading, the page's
| text and links, and a title of a sensible length.
*/

beforeEach(function () {
    config(['app.name' => 'NewMicroSaaS']);
    Cache::flush();
});

function headTitle(string $html): string
{
    expect(preg_match_all('#<title inertia>(.*?)</title>#s', $html, $m))->toBe(1);

    return html_entity_decode($m[1][0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function onlyHeading(string $html): string
{
    expect(preg_match_all('#<h1\b[^>]*>(.*?)</h1>#s', $html, $m))->toBe(1);

    return trim(html_entity_decode($m[1][0], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** One of each public page type. @return array<string, string> path => expected heading */
function publicPages(): array
{
    $category = Category::factory()->create(['name' => 'HR', 'slug' => 'hr-tools', 'description' => 'Payroll and people tools.']);
    $attio = Product::factory()->published()->create(['name' => 'Attio', 'slug' => 'attio', 'tagline' => 'The CRM that builds itself around the way your whole team already works every day', 'description' => 'Attio syncs your email.', 'alternatives_to' => ['Salesforce Marketing Cloud']]);
    $box = Product::factory()->published()->create(['name' => 'Box', 'slug' => 'box', 'tagline' => null]);
    $attio->categories()->sync([$category->id]);
    $box->categories()->sync([$category->id]);

    $author = User::factory()->create(['email_verified_at' => now()]);
    $collection = ProductCollection::query()->create(['user_id' => $author->id, 'name' => 'Picks', 'slug' => 'picks', 'is_public' => true]);
    $collection->products()->attach($attio->id, ['position' => 0]);
    BlogPost::query()->create(['title' => 'Best Free & Open-Source Uptime Monitoring and Status Page Tools for Small Teams (2027)', 'slug' => 'uptime', 'content' => '<h1>Intro</h1><p>Uptime matters.</p><script>x()</script>', 'status' => 'published', 'published_at' => now()->subDay()]);
    Page::query()->updateOrCreate(['slug' => 'privacy'], ['title' => 'Privacy Policy', 'content' => "# Data\n\nWe collect **little**.", 'status' => 'published', 'published_at' => now()->subDay()]);
    ForumPost::query()->create(['topic_id' => ForumTopic::query()->where('slug', 'general')->firstOrFail()->id, 'user_id' => $author->id, 'title' => 'Hello <b>', 'slug' => 'hello-abc', 'body' => '<p>'.str_repeat('A long enough body. ', 5).'</p>', 'score' => 1]);
    $attio->update(['owner_id' => $author->id]);
    $launch = app(ScheduleLaunch::class)->handle($author, $attio->fresh(), ['launch_date' => LaunchSettings::today()->toDateString(), 'tagline' => 'Attio is live']);

    return [
        '/' => 'Discover the tomorrow of software. Today.',
        '/products' => 'Browse products',
        '/products/attio' => 'Attio',
        '/products/box' => 'Box',
        '/products/box/alternatives' => 'Best Box Alternatives',
        '/alternatives' => 'Find Alternatives',
        '/alternatives/salesforce-marketing-cloud' => 'Best Salesforce Marketing Cloud Alternatives ('.now()->year.')',
        '/categories' => 'Categories',
        '/categories/hr-tools' => 'HR',
        '/collections' => 'Collections',
        '/collections/picks' => 'Picks',
        '/compare' => 'Compare Products',
        '/compare/attio-vs-box' => 'Attio vs Box',
        '/blog' => 'Blog & Guides',
        '/blog/uptime' => 'Best Free & Open-Source Uptime Monitoring and Status Page Tools for Small Teams (2027)',
        '/forum' => 'Community Forum',
        '/forum/t/general' => 'General',
        '/forum/hello-abc' => 'Hello <b>',
        '/launches' => 'Launches',
        "/launches/{$launch->slug}" => 'Attio',
        '/deals' => 'Deals & Perks',
        '/pricing' => 'Grow your product with social proof',
        '/tools' => 'Free website tools',
        '/tools/uptime-checker' => 'Uptime Checker',
        '/tools/seo-checker' => 'SEO Checker',
        '/tools/site-scan' => 'Site Scan',
        '/tools/utm-builder' => 'UTM Campaign URL Builder',
        '/tools/contrast-checker' => 'Color Contrast Checker',
        '/newsletter/sponsor' => 'Sponsor the NewMicroSaaS newsletter',
        '/contact' => 'Contact Us',
        '/privacy' => 'Privacy Policy',
    ];
}

it('serves exactly one real heading and a unique title of 30 to 60 characters on every public page type', function () {
    $titles = [];
    foreach (publicPages() as $path => $heading) {
        $html = $this->get($path)->assertOk()->getContent();
        $titles[$path] = headTitle($html);

        expect(onlyHeading($html))->toBe($heading, $path)
            ->and(mb_strlen($titles[$path]))->toBeGreaterThanOrEqual(PageTitle::MIN, "{$path}: {$titles[$path]}")
            ->and(mb_strlen($titles[$path]))->toBeLessThanOrEqual(PageTitle::MAX, "{$path}: {$titles[$path]}")
            ->and($html)->toContain('data-server-fallback');
    }

    expect(array_unique($titles))->toHaveCount(count($titles));
});

it('gives crawlers the text and links people see, with user text escaped', function () {
    publicPages();

    $product = $this->get('/products/attio')->getContent();
    expect($product)->toContain('Attio syncs your email.')->toContain('href="/categories/hr-tools"');
    $this->get('/categories/hr-tools')->assertSee('href="/products/attio"', false);
    $this->get('/forum/hello-abc')->assertSee('Hello &lt;b&gt;', false);
    $this->get('/privacy')->assertSee('<strong>little</strong>', false);

    // The article keeps one <h1>: headings inside the text move down a level, and scripts never get through.
    $body = str($this->get('/blog/uptime')->getContent())->after('data-server-fallback')->value();
    expect($body)->toContain('<h2>Intro</h2>')->toContain('Uptime matters.')->not->toContain('x()');
});

it('leaves private pages to the browser', function () {
    expect($this->get('/login')->assertOk()->getContent())->not->toContain('data-server-fallback');
});

it('keeps the headings in config/page_seo.php equal to the headings the pages show', function () {
    $checked = 0;
    foreach (config('page_seo') as $component => $text) {
        if (! isset($text['heading'])) {
            continue;
        }
        $source = (string) file_get_contents(resource_path("js/Pages/{$component}.tsx"));
        expect(preg_match('#<h1[^>]*>(.*?)</h1>#s', $source, $m))->toBe(1, $component);
        $shown = trim((string) preg_replace('/\s+/', ' ', html_entity_decode((string) preg_replace('#<br\s*/>#', ' ', $m[1]))));
        expect($shown)->toBe($text['heading'], $component);
        $checked++;
    }
    expect($checked)->toBeGreaterThan(15);
});

it('keeps titles an admin wrote by hand and fits the automatic ones', function () {
    $title = 'Best Free & Open-Source Uptime Monitoring and Status Page Tools for Small Teams';
    $post = BlogPost::query()->create(['title' => $title, 'slug' => 'a', 'content' => 'x', 'status' => 'published', 'published_at' => now()->subDay()]);
    $byHand = 'Our own uptime title, written by hand and deliberately longer than usual';

    $post->update(['meta_title' => $byHand]);
    expect(headTitle($this->get('/blog/a')->getContent()))->toBe($byHand);

    // A copy of the headline, or one that was simply cut off, is not a hand-written title.
    foreach ([$title, mb_substr($title, 0, 65)] as $automatic) {
        $post->update(['meta_title' => $automatic]);
        expect(headTitle($this->get('/blog/a')->getContent()))->toBe('Best Free & Open-Source Uptime Monitoring and Status Page…');
    }
});

it('gives new threads and articles short addresses and leaves existing ones alone', function () {
    $user = roleUser('admin');
    $long = 'Founders, should you build your own integrations or rely on platforms like Zapier for early adoption?';
    $topic = ForumTopic::query()->where('slug', 'general')->firstOrFail();

    $this->actingAs($user)->post('/forum', ['topic_id' => $topic->id, 'title' => $long, 'body' => 'What worked for you and why?'])->assertSessionHasNoErrors();
    $thread = ForumPost::query()->where('title', $long)->sole();
    expect($thread->slug)->toMatch('/^founders-should-you-build-your-own-integrations-or-[a-z0-9]{6}$/');

    $product = Product::factory()->published()->create(['name' => str_repeat('Long name ', 12), 'owner_id' => $user->id]);
    expect(strlen(app(EnsureLaunchForumThread::class)->handle($product)->slug))->toBeLessThanOrEqual(60);

    $old = ForumPost::query()->create(['topic_id' => $topic->id, 'user_id' => $user->id, 'title' => $long, 'slug' => 'an-old-and-very-long-address-that-search-engines-already-know-about-abcdef', 'body' => 'x', 'score' => 1]);
    $this->put("/forum/{$old->slug}", ['topic_id' => $topic->id, 'title' => $long.'!', 'body' => 'Changed text for this thread'])->assertSessionHasNoErrors();
    expect($old->fresh()->slug)->toBe($old->slug);
});
