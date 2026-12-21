<?php

use App\Domain\Extraction\Screenshot\ScreenshotServiceResponse;
use App\Domain\Extraction\Screenshot\ScreenshotServiceTransport;
use App\Domain\Tools\Jobs\RunSiteScan;
use App\Domain\Tools\Models\SiteScan;
use App\Domain\Tools\Models\SiteScanPage;
use App\Models\User;
use App\Support\Security\DnsResolver;
use App\Support\Security\HttpTransport;
use App\Support\Security\SafeFetcher;
use App\Support\Security\TransportRequest;
use App\Support\Security\TransportResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Ssrf\FakeDnsResolver;

uses(RefreshDatabase::class);

/** A website served from an array of url => html | [status, headers, body]; anything else is a 404. */
class FakeSiteTransport implements HttpTransport
{
    /** @var list<string> */
    public array $urls = [];

    public function __construct(private array $site) {}

    public function send(TransportRequest $request, callable $onHeaders, callable $onChunk): TransportResult
    {
        $this->urls[] = $request->url;
        $entry = $this->site[$request->url] ?? [404, ['content-type' => 'text/html'], 'nope'];
        [$status, $headers, $body] = is_array($entry) ? $entry : [200, ['content-type' => 'text/html; charset=utf-8'], $entry];
        if ($onHeaders($status, $headers) !== false) {
            $onChunk($body);
        }

        return new TransportResult($status, $headers, $request->pinnedIp);
    }
}

function fakeSite(array $site, array $dns = []): FakeSiteTransport
{
    $transport = new FakeSiteTransport($site);
    $resolver = new FakeDnsResolver($dns + ['acme.test' => ['93.184.216.34'], 'www.acme.test' => ['93.184.216.34'], 'other.test' => ['93.184.216.35']]);
    app()->instance(DnsResolver::class, $resolver);
    app()->instance(SafeFetcher::class, new SafeFetcher($resolver, $transport));

    return $transport;
}

function scanPage(string $title, string $body = '', string $head = ''): string
{
    return "<!doctype html><html lang=\"en\"><head><title>{$title}</title>{$head}</head><body><h1>{$title}</h1>{$body}</body></html>";
}

function sitemapXml(string ...$urls): array
{
    return [200, ['content-type' => 'application/xml'], '<urlset>'.implode('', array_map(fn ($u) => "<url><loc>{$u}</loc></url>", $urls)).'</urlset>'];
}

function robotsTxt(string $body): array
{
    return [200, ['content-type' => 'text/plain'], $body];
}

/** Runs a scan of https://acme.test for a new user and returns it. */
function runScan(?User $user = null, string $url = 'acme.test'): SiteScan
{
    $user ??= User::factory()->create();
    test()->actingAs($user)->post('/tools/site-scan', ['url' => $url])->assertRedirect();

    return SiteScan::query()->latest('id')->firstOrFail();
}

function issue(SiteScan $scan, string $id): ?array
{
    return collect($scan->issues)->firstWhere('id', $id);
}

beforeEach(function () {
    Cache::flush();
    config(['site_scan.delay_ms' => 0]);
});

it('shows the public landing page, and sends guests to sign in before scanning', function () {
    $this->get('/tools/site-scan')->assertOk()->assertInertia(fn ($p) => $p->component('Tools/SiteScan')->where('scans', []));
    $this->get('/tools/site-scan/start')->assertRedirect('/login');
    $this->post('/tools/site-scan', ['url' => 'acme.test'])->assertRedirect('/login');

    expect(SiteScan::query()->count())->toBe(0);
});

it('crawls the sitemap and links of one site and saves a report with site-wide findings', function () {
    $transport = fakeSite([
        'https://acme.test/robots.txt' => robotsTxt("User-agent: *\nDisallow: /private\nSitemap: https://acme.test/sitemap.xml\n"),
        'https://acme.test/sitemap.xml' => sitemapXml('https://acme.test/', 'https://acme.test/lonely', 'https://acme.test/hidden'),
        'https://acme.test/' => scanPage('Acme home', '<a href="/about">About us</a><a href="/twin">Twin</a><a href="gone">Gone</a><a href="/private/x">Private</a>'
            .'<a href="https://other.test/away">Partner</a><a href="/file.pdf">PDF</a><a href="/logout">Log out</a><a href="/about#team">Team</a><a href="https://www.acme.test/about?utm_source=x">About</a>'),
        'https://acme.test/about' => scanPage('Same title'),
        'https://acme.test/twin' => scanPage('Same title', '<a href="/">Home</a>'),
        'https://acme.test/lonely' => scanPage('Lonely page'),
        'https://acme.test/hidden' => scanPage('Hidden page', '', '<meta name="robots" content="noindex">'),
    ]);

    $scan = runScan();

    expect($scan->status)->toBe('done')
        ->and($scan->score)->toBeGreaterThan(0)->toBeLessThanOrEqual(100)
        ->and($scan->pages()->orderBy('url')->pluck('status', 'url')->all())->toBe([
            'https://acme.test/' => 'done', 'https://acme.test/about' => 'done', 'https://acme.test/gone' => 'error',
            'https://acme.test/hidden' => 'done', 'https://acme.test/lonely' => 'done', 'https://acme.test/twin' => 'done',
        ]);

    // Other sites, blocked paths, files and sign-out links are never requested.
    expect(implode(' ', $transport->urls))->not->toContain('other.test')->not->toContain('/private')->not->toContain('.pdf')->not->toContain('logout');

    expect(issue($scan, 'broken')['items'][0])->toEqual(['label' => 'https://acme.test/gone (HTTP 404)', 'urls' => ['https://acme.test/']])
        ->and(issue($scan, 'duplicate_title')['items'][0]['urls'])->toEqualCanonicalizing(['https://acme.test/about', 'https://acme.test/twin'])
        ->and(collect(issue($scan, 'orphans')['items'])->pluck('label')->all())->toEqualCanonicalizing(['https://acme.test/lonely', 'https://acme.test/hidden'])
        ->and(collect(issue($scan, 'noindex_in_sitemap')['items'])->pluck('label')->all())->toBe(['https://acme.test/hidden'])
        ->and(issue($scan, 'blocked'))->not->toBeNull()
        ->and(issue($scan, 'common')['items'])->not->toBeEmpty()
        ->and(issue($scan, 'no_sitemap'))->toBeNull();
});

it('opens a report and its page details only for the person who ran the scan', function () {
    fakeSite(['https://acme.test/' => scanPage('Acme home', '<a href="/about">About us</a>'), 'https://acme.test/about' => scanPage('About')]);
    $owner = User::factory()->create();
    $scan = runScan($owner);
    $about = $scan->pages()->where('url', 'https://acme.test/about')->firstOrFail();
    $report = "/tools/site-scan/{$scan->public_id}";

    $this->get($report)->assertOk()->assertInertia(fn ($p) => $p->component('Tools/SiteScanReport')
        ->where('scan.host', 'acme.test')->where('scan.status', 'done')->has('pages', 2)
        ->where('pages.0.title', 'Acme home')->where('seo.noindex', true));
    $this->get("{$report}/pages/{$about->id}")->assertOk()->assertInertia(fn ($p) => $p->component('Tools/SiteScanPage')
        ->where('report.summary.title', 'About')->where('linked_from', ['https://acme.test/']));
    $this->get($report)->assertSee('noindex, follow', false);

    $stranger = User::factory()->create();
    $otherScan = SiteScan::query()->create(['user_id' => $stranger->id, 'url' => 'https://x.test/', 'host' => 'x.test', 'status' => 'done']);
    $this->actingAs($stranger);
    $this->get($report)->assertNotFound();
    $this->get("{$report}/pages/{$about->id}")->assertNotFound();
    $this->delete($report)->assertNotFound();
    // A page id from someone else's scan does not open through your own.
    $this->get("/tools/site-scan/{$otherScan->public_id}/pages/{$about->id}")->assertNotFound();
    $this->get('/tools/site-scan')->assertInertia(fn ($p) => $p->has('scans', 1)->where('scans.0.host', 'x.test'));

    auth()->logout();
    $this->get($report)->assertRedirect('/login');

    $this->actingAs($owner)->delete($report)->assertRedirect('/tools/site-scan');
    expect(SiteScan::query()->whereKey($scan->id)->exists())->toBeFalse()
        ->and(SiteScanPage::query()->where('site_scan_id', $scan->id)->count())->toBe(0);
});

it('stops at the page limit', function () {
    config(['site_scan.max_pages' => 3]);
    $links = implode('', array_map(fn ($i) => "<a href=\"/p{$i}\">Page {$i}</a>", range(1, 9)));
    $site = ['https://acme.test/' => scanPage('Home', $links)];
    foreach (range(1, 9) as $i) {
        $site["https://acme.test/p{$i}"] = scanPage("Page {$i}", $links);
    }
    fakeSite($site);

    expect(runScan()->pages()->count())->toBe(3);
});

it('continues in a new job when its time slice is used up', function () {
    config(['site_scan.job_budget_seconds' => 0]);
    fakeSite(['https://acme.test/' => scanPage('Home', '<a href="/a">A page</a><a href="/b">B page</a>'), 'https://acme.test/a' => scanPage('A'), 'https://acme.test/b' => scanPage('B')]);
    Queue::fake();
    $scan = runScan();
    Queue::assertPushed(RunSiteScan::class, 1);

    $job = new RunSiteScan($scan->id);
    app()->call([$job, 'handle']);
    expect($scan->fresh()->status)->toBe('running')->and($scan->pages()->where('status', 'done')->count())->toBe(1);
    Queue::assertPushed(RunSiteScan::class, 2);

    foreach (range(1, 3) as $i) {
        app()->call([$job, 'handle']);
    }
    expect($scan->fresh()->status)->toBe('done')->and($scan->pages()->where('status', 'done')->count())->toBe(3);
});

it('respects a robots.txt that closes the site, and explains unreachable sites', function () {
    $transport = fakeSite([
        'https://acme.test/' => scanPage('Home', '<a href="/a">A page</a>'),
        'https://acme.test/robots.txt' => robotsTxt("User-agent: *\nDisallow: /\n"),
    ]);
    $scan = runScan();
    expect($scan->status)->toBe('failed')->and($scan->error)->toContain('robots.txt')->and($scan->pages()->count())->toBe(0)
        ->and($transport->urls)->not->toContain('https://acme.test/a');

    fakeSite([], ['acme.test' => ['10.0.0.5']]);
    $private = runScan();
    expect($private->status)->toBe('failed')->and($private->error)->toBe("We couldn't reach that website.");
});

it('allows one running scan at a time and a daily number of scans', function () {
    Queue::fake();
    config(['site_scan.per_user_per_day' => 2]);
    $user = User::factory()->create();
    $first = runScan($user);

    $this->post('/tools/site-scan', ['url' => 'acme.test'])->assertSessionHasErrors('url');
    expect(SiteScan::query()->count())->toBe(1);

    $first->update(['status' => 'done']);
    $second = runScan($user);
    $second->update(['status' => 'done']);
    // Deleting reports does not give scans back.
    $this->delete("/tools/site-scan/{$first->public_id}");
    $this->delete("/tools/site-scan/{$second->public_id}");
    $this->post('/tools/site-scan', ['url' => 'acme.test'])->assertSessionHasErrors('url');
    expect(SiteScan::query()->count())->toBe(0);

    $this->travel(1)->days();
    $this->post('/tools/site-scan', ['url' => 'acme.test'])->assertSessionHasNoErrors();
});

it('rejects addresses that are not public websites', function (string $url) {
    Queue::fake();
    $this->actingAs(User::factory()->create())->post('/tools/site-scan', ['url' => $url])->assertSessionHasErrors('url');
    Queue::assertNothingPushed();
})->with(['', 'ftp://acme.test', 'http://127.0.0.1/', 'https://localhost/', 'https://user:pw@acme.test/']);

it('shows a scan whose worker died as failed and lets the user start again', function () {
    Queue::fake();
    $user = User::factory()->create();
    $scan = runScan($user);
    $this->travel(11)->minutes();

    $this->get("/tools/site-scan/{$scan->public_id}")->assertInertia(fn ($p) => $p->where('scan.status', 'failed'));
    $this->post('/tools/site-scan', ['url' => 'acme.test'])->assertSessionHasNoErrors();
});

it('audits JavaScript-built pages after rendering them in the browser service', function () {
    $shell = '<!doctype html><html><head><title>App</title></head><body><div id="app"></div></body></html>';
    fakeSite(['https://acme.test/' => $shell, 'https://acme.test/pricing' => scanPage('Pricing', str_repeat('<p>Plans for every team size.</p>', 60))]);
    config(['screenshots.driver' => 'http', 'screenshots.service_url' => 'http://screenshot-service:3000', 'screenshots.token' => str_repeat('t', 24)]);
    $calls = new ArrayObject;
    app()->bind(ScreenshotServiceTransport::class, fn () => new class($calls) implements ScreenshotServiceTransport
    {
        public function __construct(private ArrayObject $calls) {}

        public function post(string $path, array $json, array $headers, int $timeoutSeconds): ScreenshotServiceResponse
        {
            $this->calls[] = [$path, $json['url']];

            return new ScreenshotServiceResponse(200, ['html' => '<html><body><div id="app"><h1>Rendered</h1><h2>More</h2><p>'.str_repeat('Real words here. ', 120).'</p><a href="/pricing">Pricing</a></div></body></html>']);
        }
    });

    $scan = runScan();
    $home = $scan->pages()->where('url', 'https://acme.test/')->firstOrFail();
    $checks = collect($home->report['checks'])->pluck('status', 'id');

    // Only the empty page was opened in the browser, and its rendered link was followed.
    expect($calls->getArrayCopy())->toBe([['/render', 'https://acme.test/']])
        ->and($home->rendered)->toBeTrue()
        ->and($home->report['rendering']['level'])->toBe('rendered')
        ->and($home->report['summary']['h1'])->toBe('Rendered')
        ->and($checks['h1'])->toBe('pass')
        ->and($checks['no_js_content'])->toBe('fail')
        ->and($scan->pages()->where('url', 'https://acme.test/pricing')->value('status'))->toBe('done');

    // The single-page checker gets the same second look through its polling endpoint.
    $report = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->assertOk()->json();
    expect($report['rendered_key'])->toBe(sha1('https://acme.test/'));
    $this->getJson('/tools/seo-checker/rendered/'.$report['rendered_key'])->assertOk()
        ->assertJsonPath('status', 'done')->assertJsonPath('report.summary.h1', 'Rendered');
    $this->getJson('/tools/seo-checker/rendered/'.str_repeat('a', 40))->assertJsonPath('status', 'unavailable');
});

it('lists the tool in the sitemap and keeps reports out of it', function () {
    Storage::fake('local');
    fakeSite(['https://acme.test/' => scanPage('Home')]);
    $scan = runScan();
    Cache::flush();

    $static = $this->get('/sitemaps/static-1.xml')->assertOk()->getContent();
    expect($static)->toContain('/tools/site-scan')->not->toContain($scan->public_id);
});
