<?php

use App\Support\Security\SafeFetcher;
use Illuminate\Support\Facades\Cache;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

/** Public site tools: every outbound request goes through a scripted SafeFetcher (no real network). */
function toolsFakeSite(array $steps, array $dns = ['acme.test' => ['93.184.216.34']]): FakeTransport
{
    $transport = new FakeTransport($steps, true);
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver($dns), $transport));

    return $transport;
}

function toolsHtml(string $html): array
{
    return ['status' => 200, 'headers' => ['content-type' => 'text/html; charset=utf-8'], 'chunks' => [$html]];
}

beforeEach(fn () => Cache::flush());

it('serves the tools pages publicly', function () {
    $this->get('/tools')->assertOk()->assertInertia(fn ($p) => $p->component('Tools/Index'));
    $this->get('/tools/uptime-checker')->assertOk()->assertInertia(fn ($p) => $p->component('Tools/UptimeChecker'));
    $this->get('/tools/seo-checker')->assertOk()->assertInertia(fn ($p) => $p->component('Tools/SeoChecker'));
});

it('reports a reachable website as up, adding https:// to a bare domain', function () {
    $transport = toolsFakeSite([toolsHtml('<html>ok</html>')]);

    $this->postJson('/tools/uptime-checker', ['url' => 'acme.test'])
        ->assertOk()
        ->assertJson(['url' => 'https://acme.test', 'is_up' => true, 'status_code' => 200, 'redirects' => 0]);

    expect($transport->requests)->toHaveCount(1);
});

it('reports a 5xx website as down with its status code', function () {
    toolsFakeSite([['status' => 503, 'headers' => ['content-type' => 'text/html'], 'chunks' => ['oops']]]);

    $this->postJson('/tools/uptime-checker', ['url' => 'https://acme.test'])
        ->assertOk()
        ->assertJson(['is_up' => false, 'status_code' => 503]);
});

it('never connects to a private address and answers exactly like an unreachable site', function () {
    $transport = toolsFakeSite([toolsHtml('secret')], ['internal.acme.test' => ['10.0.0.5'], 'gone.acme.test' => []]);

    $private = $this->postJson('/tools/uptime-checker', ['url' => 'https://internal.acme.test'])->assertOk()->json();
    $missing = $this->postJson('/tools/uptime-checker', ['url' => 'https://gone.acme.test'])->assertOk()->json();

    expect($transport->requests)->toBeEmpty()
        ->and($private['is_up'])->toBeFalse()
        ->and($private['status_code'])->toBeNull()
        ->and($private['message'])->toBe($missing['message']);
});

it('rejects malformed and non-http URLs with a 422', function (string $url) {
    toolsFakeSite([toolsHtml('x')]);

    $this->postJson('/tools/uptime-checker', ['url' => $url])->assertStatus(422)->assertJsonValidationErrors('url');
    $this->postJson('/tools/seo-checker', ['url' => $url])->assertStatus(422)->assertJsonValidationErrors('url');
})->with(['', 'ftp://acme.test/file', 'http://127.0.0.1/', 'https://user:pw@acme.test/', 'https://localhost/']);

it('rate limits the tools per IP', function () {
    toolsFakeSite([toolsHtml('ok')]);

    foreach (range(1, 10) as $i) {
        $this->postJson('/tools/uptime-checker', ['url' => "https://acme.test/?n={$i}"])->assertOk();
    }
    $this->postJson('/tools/uptime-checker', ['url' => 'https://acme.test/?n=11'])->assertStatus(429);
});

it('scores a well-optimised page highly and explains every check', function () {
    $words = str_repeat('Acme helps teams ship faster with reliable tools. ', 40);
    $page = <<<HTML
        <!doctype html><html lang="en"><head>
        <title>Acme: reliable project tools for fast teams</title>
        <meta name="description" content="Acme gives product teams fast, reliable project management with roadmaps, sprints and reports in one place.">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="canonical" href="https://acme.test/"><link rel="icon" href="/favicon.ico">
        <meta property="og:title" content="Acme"><meta property="og:description" content="Fast teams"><meta property="og:image" content="https://acme.test/og.png">
        <meta name="twitter:card" content="summary_large_image">
        <script type="application/ld+json">{"@type":"Organization"}</script>
        </head><body><h1>Ship faster with Acme</h1><h2>Features</h2><p>{$words}</p>
        <img src="/a.png" alt="Dashboard"><a href="/pricing">Pricing</a><a href="https://other.test">Partner</a></body></html>
        HTML;

    toolsFakeSite([
        toolsHtml($page),
        ['status' => 200, 'headers' => ['content-type' => 'text/plain'], 'chunks' => ["User-agent: *\nAllow: /\nSitemap: https://acme.test/sitemap.xml\n"]],
        ['status' => 200, 'headers' => ['content-type' => 'application/xml'], 'chunks' => ['<urlset/>']],
    ]);

    $report = $this->postJson('/tools/seo-checker', ['url' => 'acme.test'])->assertOk()->json();
    $statuses = collect($report['checks'])->pluck('status', 'id');

    expect($report['score'])->toBeGreaterThanOrEqual(90)
        ->and($report['summary']['title'])->toBe('Acme: reliable project tools for fast teams')
        ->and($report['summary']['h1'])->toBe('Ship faster with Acme')
        ->and($statuses['title'])->toBe('pass')
        ->and($statuses['description'])->toBe('pass')
        ->and($statuses['h1'])->toBe('pass')
        ->and($statuses['open_graph'])->toBe('pass')
        ->and($statuses['robots_txt'])->toBe('pass')
        ->and($statuses['sitemap'])->toBe('pass')
        ->and($statuses['indexable'])->toBe('pass')
        ->and(count($report['checks']))->toBeGreaterThanOrEqual(30)
        ->and(collect($report['checks'])->pluck('id')->duplicates()->all())->toBe([]);
});

it('flags a page that is missing the basics and blocks crawlers', function () {
    toolsFakeSite([
        toolsHtml('<html><head><meta name="robots" content="noindex"></head><body><img src="a.png"><p>Hi</p></body></html>'),
        ['status' => 200, 'headers' => ['content-type' => 'text/plain'], 'chunks' => ["User-agent: *\nDisallow: /\n"]],
        ['status' => 404, 'headers' => ['content-type' => 'text/html'], 'chunks' => ['nope']],
    ]);

    $report = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test'])->assertOk()->json();
    $statuses = collect($report['checks'])->pluck('status', 'id');

    expect($report['score'])->toBeLessThan(40)
        ->and($statuses['title'])->toBe('fail')
        ->and($statuses['description'])->toBe('fail')
        ->and($statuses['indexable'])->toBe('fail')
        ->and($statuses['h1'])->toBe('fail')
        ->and($statuses['image_alt'])->toBe('fail')
        ->and($statuses['robots_txt'])->toBe('fail')
        ->and($statuses['sitemap'])->toBe('warn');
});

it('returns page text as plain data, never markup it renders', function () {
    toolsFakeSite([
        toolsHtml('<html><head><title>&lt;script&gt;alert(1)&lt;/script&gt; Evil</title></head><body></body></html>'),
        ['status' => 404, 'headers' => ['content-type' => 'text/plain'], 'chunks' => ['']],
    ]);

    $report = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test'])->assertOk()->json();

    // Decoded once into a plain string; React renders it as text.
    expect($report['summary']['title'])->toBe('<script>alert(1)</script> Evil');
});

it('caches an SEO report so repeated checks do not refetch the site', function () {
    $transport = toolsFakeSite([toolsHtml('<html><head><title>Cached</title></head></html>')]);

    $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test'])->assertOk();
    $fetches = count($transport->requests);
    $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test'])->assertOk()->assertJsonPath('summary.title', 'Cached');

    expect(count($transport->requests))->toBe($fetches);
});
