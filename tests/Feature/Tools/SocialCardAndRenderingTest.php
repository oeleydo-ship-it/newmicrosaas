<?php

use App\Support\Security\SafeFetcher;
use Illuminate\Support\Facades\Cache;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

/** Page → robots.txt → sitemap → (optional) social image, all scripted; no real network. */
function socialFakeSite(string $html, ?array $image = null, array $dns = ['acme.test' => ['93.184.216.34'], 'cdn.acme.test' => ['93.184.216.35']]): FakeTransport
{
    $steps = [
        ['status' => 200, 'headers' => ['content-type' => 'text/html; charset=utf-8'], 'chunks' => [$html]],
        ['status' => 404, 'headers' => ['content-type' => 'text/plain'], 'chunks' => ['']],
        ['status' => 404, 'headers' => ['content-type' => 'text/html'], 'chunks' => ['']],
    ];
    if ($image !== null) {
        $steps[] = $image;
    }
    $transport = new FakeTransport($steps);
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver($dns), $transport));

    return $transport;
}

function socialPng(int $w, int $h): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 240, 90, 40));
    ob_start();
    imagepng($img);

    return (string) ob_get_clean();
}

beforeEach(fn () => Cache::flush());

it('serves the client-side UTM builder and contrast checker pages', function () {
    $this->get('/tools/utm-builder')->assertOk()->assertInertia(fn ($p) => $p->component('Tools/UtmBuilder'));
    $this->get('/tools/contrast-checker')->assertOk()->assertInertia(fn ($p) => $p->component('Tools/ContrastChecker'));
    // Nothing to post to: these tools never send data to the server.
    $this->post('/tools/utm-builder')->assertStatus(405);
});

it('builds a social card preview from Open Graph and Twitter tags, with the image fetched safely', function () {
    $html = <<<'HTML'
        <html><head><title>Acme home</title>
        <meta property="og:title" content="Acme: ship faster"><meta property="og:description" content="Roadmaps and sprints">
        <meta property="og:site_name" content="Acme"><meta property="og:image" content="/img/og.png">
        <meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="Acme on X">
        </head><body><h1>Acme</h1></body></html>
        HTML;
    $transport = socialFakeSite($html, ['status' => 200, 'headers' => ['content-type' => 'image/png'], 'chunks' => [socialPng(1200, 630)]]);

    $social = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->assertOk()->json('social');

    expect($social['title'])->toBe('Acme: ship faster')
        ->and($social['description'])->toBe('Roadmaps and sprints')
        ->and($social['site_name'])->toBe('Acme')
        ->and($social['host'])->toBe('acme.test')
        ->and($social['twitter'])->toBe(['card' => 'summary_large_image', 'title' => 'Acme on X', 'description' => 'Roadmaps and sprints'])
        ->and($social['image']['status'])->toBe('ok')
        ->and($social['image']['url'])->toBe('https://acme.test/img/og.png')
        ->and([$social['image']['width'], $social['image']['height']])->toBe([1200, 630])
        ->and($social['image']['preview'])->toStartWith('data:image/webp;base64,')
        ->and($social['notes'])->toBe([]);

    // The relative og:image was resolved and fetched through SafeFetcher (4th request).
    expect($transport->requests)->toHaveCount(4)
        ->and($transport->requests[3]->url)->toBe('https://acme.test/img/og.png');
});

it('falls back to the title and meta description and explains what is missing', function () {
    socialFakeSite('<html><head><title>Plain page</title><meta name="description" content="Just a page"></head><body></body></html>');

    $social = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->assertOk()->json('social');

    expect($social['title'])->toBe('Plain page')
        ->and($social['description'])->toBe('Just a page')
        ->and($social['image'])->toBeNull()
        ->and($social['twitter']['card'])->toBeNull()
        ->and(implode(' ', $social['notes']))->toContain('No og:title')->toContain('No og:image')->toContain('No twitter:card');
});

it('never fetches a social image from a private address', function () {
    $transport = socialFakeSite(
        '<html><head><meta property="og:image" content="https://internal.acme.test/og.png"></head><body></body></html>',
        null,
        ['acme.test' => ['93.184.216.34'], 'internal.acme.test' => ['10.0.0.8']],
    );

    $social = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->assertOk()->json('social');

    expect($social['image']['status'])->toBe('unreachable')
        ->and($social['image']['preview'])->toBeNull()
        ->and(collect($transport->requests)->pluck('url')->all())->not->toContain('https://internal.acme.test/og.png');
});

it('refuses SVG or non-image content as a preview image', function (string $type, string $body) {
    socialFakeSite(
        '<html><head><meta property="og:image" content="https://cdn.acme.test/og"></head><body></body></html>',
        ['status' => 200, 'headers' => ['content-type' => $type], 'chunks' => [$body]],
    );

    $image = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->assertOk()->json('social.image');

    expect($image['status'])->toBe('unreachable')->and($image['preview'])->toBeNull();
})->with([
    'svg' => ['image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'html' => ['text/html', '<html>not an image</html>'],
    'lying png' => ['image/png', '<script>alert(1)</script>'],
]);

it('ignores javascript: and data: image URLs without fetching them', function () {
    $transport = socialFakeSite('<html><head><meta property="og:image" content="javascript:alert(1)"></head><body></body></html>');

    $social = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->assertOk()->json('social');

    expect($social['image'])->toBeNull()->and($transport->requests)->toHaveCount(3);
});

it('warns about a small social image', function () {
    socialFakeSite(
        '<html><head><meta property="og:image" content="https://cdn.acme.test/small.png"></head><body></body></html>',
        ['status' => 200, 'headers' => ['content-type' => 'image/png'], 'chunks' => [socialPng(300, 150)]],
    );

    $notes = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->assertOk()->json('social.notes');

    expect(implode(' ', $notes))->toContain('300×150 px');
});

it('flags a likely JavaScript-rendered page as uncertain, without claiming content is missing', function () {
    socialFakeSite('<html><head><title>App</title><script src="/a.js"></script><script src="/b.js"></script><script src="/c.js"></script></head>'
        .'<body><div id="root"></div><noscript>You need to enable JavaScript to run this app.</noscript></body></html>');

    $report = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->assertOk()->json();
    $rendering = $report['rendering'];

    expect($rendering['level'])->toBe('likely')
        ->and($rendering['signals'])->toContain('an empty app container (#root)')
        ->and($rendering['message'])->toContain('probably rendered with JavaScript')
        ->and($rendering['message'])->toContain('does not mean the content is missing')
        ->and(collect($report['checks'])->firstWhere('id', 'content')['detail'])->toContain('before JavaScript runs')
        // Without a browser the note is informational only: nothing is scored on a guess.
        ->and(collect($report['checks'])->pluck('id'))->not->toContain('no_js_content');
});

it('reports a possible JavaScript-rendered page with a softer level', function () {
    $words = str_repeat('word ', 80);
    socialFakeSite("<html><body><div id=\"__next\"></div><p>{$words}</p></body></html>");

    expect($this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->json('rendering.level'))->toBe('possible');
});

it('does not flag a normal server-rendered page', function () {
    $words = str_repeat('Acme helps teams ship faster. ', 60);
    socialFakeSite("<html><body><div id=\"app\"><h1>Acme</h1><p>{$words}</p></div><script src=\"/a.js\"></script></body></html>");

    $rendering = $this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->json('rendering');

    expect($rendering['level'])->toBe('none')->and($rendering['message'])->toBeNull();
});

it('does not flag a short page that shows no sign of client-side rendering', function () {
    socialFakeSite('<html><body><h1>Coming soon</h1><p>We launch next week.</p></body></html>');

    expect($this->postJson('/tools/seo-checker', ['url' => 'https://acme.test/'])->json('rendering.level'))->toBe('none');
});
