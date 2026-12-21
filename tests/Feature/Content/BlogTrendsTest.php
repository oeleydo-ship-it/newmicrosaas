<?php

use App\Domain\Content\Automation\AutomationEngine;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Automation\TopicBacklog;
use App\Domain\Content\Automation\TrendRadar;
use App\Domain\Content\Enums\BlogScheduleStatus as S;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTopic;
use App\Support\Security\DnsResolver;
use App\Support\Security\HttpTransport;
use App\Support\Security\SafeFetcher;
use App\Support\Security\TransportRequest;
use App\Support\Security\TransportResult;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeBlogAi;
use Tests\Support\Ssrf\FakeDnsResolver;

const NEWS_SUMMARY = 'Acme released a model called Lantern that runs on ordinary laptops. It is free for small companies and works without a connection.';

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->travelTo('2026-12-20 10:00:00');
});

function trendRss(array ...$items): array
{
    return ['application/rss+xml; charset=UTF-8', '<?xml version="1.0"?><rss version="2.0"><channel>'.implode('', array_map(fn ($i) => "<item><title>{$i[0]}</title><link>{$i[1]}</link><pubDate>{$i[2]}</pubDate><description><![CDATA[<p>".($i[3] ?? '').'</p>]]></description></item>', $items)).'</channel></rss>'];
}

/** The web as the application sees it: url => [content type, body]; everything else answers 403, as many news sites do to robots. */
function trendWeb(array $pages): object
{
    $transport = new class($pages) implements HttpTransport
    {
        public array $urls = [];

        public function __construct(private array $pages) {}

        public function send(TransportRequest $request, callable $onHeaders, callable $onChunk): TransportResult
        {
            $this->urls[] = $request->url;
            [$type, $body] = $this->pages[$request->url] ?? ['text/html', 'no'];
            $status = isset($this->pages[$request->url]) ? 200 : 403;
            if ($onHeaders($status, ['content-type' => $type]) !== false) {
                $onChunk($body);
            }

            return new TransportResult($status, ['content-type' => $type], $request->pinnedIp);
        }
    };
    $dns = new FakeDnsResolver(array_fill_keys(['one.test', 'two.test', 'hn.test', 'other.test'], ['93.184.216.34']));
    app()->instance(DnsResolver::class, $dns);
    app()->instance(SafeFetcher::class, new SafeFetcher($dns, $transport));
    config(['blog.trends.feeds' => ['One' => 'https://one.test/feed', 'Two' => 'https://two.test/feed', 'Hacker News' => 'https://hn.test/api']]);

    return $transport;
}

function trendNews(): object
{
    return trendWeb([
        'https://one.test/feed' => trendRss(['Acme ships Lantern', 'https://one.test/lantern', 'Sat, 19 Dec 2026 09:00:00 +0000', NEWS_SUMMARY], ['Old story', 'https://one.test/old', 'Tue, 01 Dec 2026 09:00:00 +0000', NEWS_SUMMARY]),
        'https://two.test/feed' => ['application/atom+xml', '<feed xmlns="http://www.w3.org/2005/Atom"><entry><title>A small model &amp;amp; a big step</title><link rel="self" href="https://two.test/x"/><link rel="alternate" href="https://two.test/small"/><published>2026-12-20T08:00:00Z</published><summary type="html">&lt;b&gt;Lantern&lt;/b&gt; needs no server, its makers say, and that changes who can use it.</summary></entry></feed>'],
        'https://hn.test/api' => ['application/json', json_encode(['hits' => [['title' => 'Lantern runs offline', 'url' => 'https://other.test/a', 'created_at' => '2026-12-20T07:00:00Z', 'points' => 250], ['title' => 'Ask HN: no link', 'created_at' => '2026-12-20T07:00:00Z', 'points' => 9]]])],
    ]);
}

function trendTopic(array $with = []): array
{
    return $with + ['reports' => [1, 2, 3], 'title' => 'What offline AI models mean for small teams', 'primary_keyword' => 'offline AI models', 'secondary_keywords' => ['local AI'], 'format' => 'trends', 'category' => 'AI', 'angle' => 'When to use one.', 'relevance' => 80];
}

function trendSearch(): BlogGenerationRun
{
    return app(GenerationRuns::class)->startDiscovery()->refresh();
}

it('reads RSS, Atom and Hacker News, keeps recent reports with a link and mixes the outlets', function () {
    trendNews();
    ['items' => $items, 'failed' => $failed] = app(TrendRadar::class)->latest();
    expect($failed)->toBe([])->and(array_column($items, 'url'))->toBe(['https://one.test/lantern', 'https://two.test/small', 'https://other.test/a'])
        ->and($items[0]['summary'])->toBe(NEWS_SUMMARY)->and($items[1]['title'])->toBe('A small model & a big step')->and($items[1]['summary'])->toStartWith('Lantern needs no server')->and($items[2]['points'])->toBe(250);
});

it('goes on without feeds that fail, are broken or carry a document type', function () {
    trendWeb(['https://one.test/feed' => ['application/xml', '<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><rss><channel><item><title>&a;</title></item></channel></rss>'], 'https://hn.test/api' => ['application/json', '{"hits": 5}']]);
    expect(app(TrendRadar::class)->latest())->toBe(['items' => [], 'failed' => ['One', 'Two', 'Hacker News']]);

    $ai = FakeBlogAi::install(['trends_enabled' => true]);
    $run = trendSearch();
    expect($run->status)->toBe('succeeded')->and($ai->calls)->toBe(['topics'])->and(BlogTopic::query()->where('source', 'ai')->count())->toBeGreaterThan(5);
    expect(BlogGenerationLog::query()->where('event', 'feeds')->value('message'))->toContain('One, Two, Hacker News');
});

it('turns current reports into topics with real sources, ahead of lasting subjects', function () {
    trendNews();
    $ai = FakeBlogAi::install(['trends_enabled' => true, 'topics_to_avoid' => ['gambling']]);
    $prompt = '';
    $ai->override['trends'] = function (array $body) use (&$prompt) {
        $prompt = $body['messages'][1]['content'];

        return ['topics' => [
            trendTopic(['reports' => [1, 2, 3, 3, 99, 0], 'sources' => [['url' => 'https://evil.test']], 'search_volume' => 5000]),
            trendTopic(['reports' => [99], 'title' => 'A subject without any report', 'primary_keyword' => 'made up']),
            trendTopic(['reports' => [3], 'title' => 'Only a headline is known here', 'primary_keyword' => 'headline only']),
            trendTopic(['reports' => [1], 'title' => 'Gambling with chatbots', 'primary_keyword' => 'gambling bots']),
        ]];
    };
    trendSearch();

    expect($prompt)->toContain('[1] One, 2026-12-19: Acme ships Lantern')->toContain('Artificial intelligence first')->not->toContain('Old story');
    $topic = BlogTopic::query()->where('source', 'trend')->sole();
    expect(array_column($topic->sources, 'url'))->toBe(['https://one.test/lantern', 'https://two.test/small', 'https://other.test/a'])
        ->and($topic->trend)->toBe(85)->and($topic->search_volume)->toBeNull()->and($topic->expires_at->toDateString())->toBe('2026-12-25');
    expect(BlogTopic::query()->where('source', 'ai')->exists())->toBeTrue();
    expect(app(TopicBacklog::class)->take()->id)->toBe($topic->id);
});

it('does not write about news that has become old', function () {
    trendNews();
    FakeBlogAi::install(['trends_enabled' => true, 'enabled' => false])->override['trends'] = fn () => ['topics' => [trendTopic()]];
    trendSearch();
    $this->travel(6)->days();
    expect(app(TopicBacklog::class)->take()->source)->toBe('ai');
    app(AutomationEngine::class)->tick();
    $topic = BlogTopic::query()->where('source', 'trend')->sole();
    expect($topic->status)->toBe('expired');

    $this->actingAs(roleUser('admin'))->get('/admin/blog/topics?status=expired')->assertOk()->assertInertia(fn ($p) => $p->where('topics.data.0.id', $topic->id)->where('topics.data.0.sources.0.outlet', 'One')->missing('topics.data.0.sources.0.summary'));
});

it('looks for trends every day although the backlog is full, and not at all when switched off', function () {
    trendNews();
    $ai = FakeBlogAi::install(['trends_enabled' => true]);
    foreach (range(1, 12) as $i) {
        BlogTopic::query()->create(['title' => "Subject {$i}", 'fingerprint' => sha1("s{$i}"), 'source' => 'manual', 'status' => 'backlog', 'relevance' => 50, 'priority' => 50, 'format' => 'guide', 'secondary_keywords' => []]);
    }
    $settings = BlogAutomationSettings::current();
    $settings->update(['last_discovery_at' => now()->subHours(21), 'trends_enabled' => false]);
    app(AutomationEngine::class)->tick();
    expect($ai->count('trends'))->toBe(0);

    $settings->update(['trends_enabled' => true]);
    app(AutomationEngine::class)->tick();
    app(AutomationEngine::class)->tick();
    expect($ai->count('trends'))->toBe(1)->and($ai->count('topics'))->toBe(0);
});

/** Writes the article about the trending topic; $text is what the model puts into the first part. */
function trendArticle(FakeBlogAi $ai, string $text): BlogGenerationSchedule
{
    $ai->override['trends'] = fn () => ['topics' => [trendTopic()]];
    $ai->override['revise'] = fn () => ['markdown' => $text."\n\n".FakeBlogAi::article()];
    $ai->override['write'] = fn (array $b, int $n) => ['markdown' => ($n === 1 ? $text."\n\n" : '').implode("\n\n", array_map(fn ($i) => "## Part {$n} number {$i}\n\n".FakeBlogAi::prose(290), range(1, 3)))];
    trendSearch();
    $entry = BlogGenerationSchedule::query()->create(['slot_key' => 'manual:t', 'origin' => 'manual', 'status' => S::Planned, 'blog_topic_id' => BlogTopic::query()->where('source', 'trend')->value('id'), 'generate_at' => now(), 'timezone' => 'UTC', 'options' => []]);
    app(GenerationRuns::class)->start($entry);

    return $entry->refresh();
}

it('writes from the reports and keeps their links, even when the outlet turns robots away', function () {
    $web = trendNews();
    $ai = FakeBlogAi::install(['trends_enabled' => true, 'enabled' => false]);
    $seen = [];
    foreach (['outline', 'review'] as $operation) {
        $ai->override[$operation] = function (array $body) use (&$seen, $operation) {
            $seen[$operation] = $body['messages'][1]['content'];
        };
    }
    $entry = trendArticle($ai, 'Offline AI models are here: [Acme has shown one](https://one.test/lantern). See [more](https://unknown.test/x).');
    $post = BlogPost::query()->sole();
    expect($seen['outline'])->toContain('Link: https://one.test/lantern')->toContain(NEWS_SUMMARY)->and($seen['review'])->toContain('Link: https://two.test/small');
    expect($post->content)->toContain('href="https://one.test/lantern"')->not->toContain('unknown.test')->and($web->urls)->not->toContain('https://one.test/lantern');
    $checks = collect($post->validation['checks'])->keyBy('key');
    expect($checks['sources']['status'])->toBe('pass')->and($checks['own_words']['status'])->toBe('pass')->and($entry->status)->toBe(S::Scheduled);
});

it('holds back a news article that names no source or copies the report', function (string $text, string $check) {
    trendNews();
    $ai = FakeBlogAi::install(['trends_enabled' => true, 'enabled' => false]);
    $entry = trendArticle($ai, $text);
    $post = BlogPost::query()->sole();
    expect(collect($post->validation['checks'])->keyBy('key')[$check]['status'])->toBe('fail')->and($post->status)->toBe('review')->and($entry->status)->toBe(S::AwaitingApproval);
})->with([
    'no source' => ['Offline AI models are here and Acme has shown one.', 'sources'],
    'copied' => ['Offline AI models: [report](https://one.test/lantern). '.NEWS_SUMMARY, 'own_words'],
]);
