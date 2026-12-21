<?php

use App\Domain\Tools\Services\SeoAnalyzer;
use App\Domain\Tools\Support\RobotsTxt;
use App\Domain\Tools\Support\SiteUrl;
use App\Support\Security\FetchedPage;

/** @return array{0: array<string, string>, 1: array<string, mixed>} status by check id, and the whole report */
function inspectHtml(string $html, array $headers = [], string $url = 'https://acme.test/page'): array
{
    $report = app(SeoAnalyzer::class)->inspect(new FetchedPage($url, 200, 'text/html', $html, [], $headers), 100);

    return [collect($report['checks'])->pluck('status', 'id')->all(), $report];
}

it('finds indexing blocks sent in the response headers', function (string $header, string $expected) {
    expect(inspectHtml('<html></html>', ['x-robots-tag' => $header])[0]['x_robots'])->toBe($expected);
})->with([
    ['noindex, nofollow', 'fail'], ['none', 'fail'], ['googlebot: noindex', 'fail'],
    ['max-snippet:50', 'pass'], ['unavailable_after: 25 Jun 2030', 'pass'], ['otherbot: noindex', 'pass'],
]);

it('checks where the canonical link points', function (string $links, ?string $expected) {
    expect(inspectHtml("<html><head>{$links}</head></html>")[0]['canonical_target'] ?? null)->toBe($expected);
})->with([
    'self' => ['<link rel="canonical" href="https://acme.test/page">', 'pass'],
    'self with www and slash' => ['<link rel="canonical" href="https://www.acme.test/page/">', 'pass'],
    'other page' => ['<link rel="canonical" href="https://acme.test/">', 'warn'],
    'relative' => ['<link rel="canonical" href="/page">', 'warn'],
    'two of them' => ['<link rel="canonical" href="https://acme.test/page"><link rel="canonical" href="https://acme.test/x">', 'warn'],
    'missing (reported by the canonical check)' => ['', null],
]);

it('flags skipped heading levels, broken structured data, insecure resources and vague links', function () {
    [$bad] = inspectHtml('<html><head><script src="/a.js"></script><script type="application/ld+json">{oops</script></head>'
        .'<body><h1>A</h1><h3>B</h3><img src="http://acme.test/x.png"><a href="/x">Click here</a></body></html>');
    [$good, $report] = inspectHtml('<!doctype html><html><head><meta charset="utf-8"><script defer src="/a.js"></script>'
        .'<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"Organization"},{"@type":["WebSite","Thing"]}]}</script></head>'
        .'<body><h1>A</h1><h2>B</h2><h3>C</h3><h2>D</h2><img src="/x.png" width="10" height="10" alt=""><a href="/x">Pricing plans</a></body></html>',
        ['content-encoding' => 'br', 'strict-transport-security' => 'max-age=1']);

    foreach (['heading_order' => 'warn', 'schema_valid' => 'fail', 'mixed_content' => 'fail', 'link_text' => 'warn', 'render_blocking' => 'warn', 'image_size' => 'warn', 'doctype' => 'warn', 'charset' => 'warn', 'hsts' => 'warn'] as $id => $status) {
        expect($bad[$id])->toBe($status, $id)->and($good[$id])->toBe('pass', $id);
    }
    expect($good['compression'])->toBe('pass')
        ->and(collect($report['checks'])->firstWhere('id', 'schema_valid')['detail'])->toContain('Organization, WebSite, Thing')
        ->and(collect($report['checks'])->pluck('group')->unique()->all())->each->toBeIn(['Indexing', 'Content', 'Performance', 'Sharing and rich results', 'Technical']);
});

it('warns about large uncompressed HTML and awkward addresses', function () {
    [$checks] = inspectHtml('<html><body>'.str_repeat('<p>Some text</p>', 40000).'</body></html>', [], 'https://acme.test/My_Page?a=1&b=2&c=3&d=4');

    expect($checks['compression'])->toBe('warn')->and($checks['page_size'])->toBe('warn')->and($checks['url_structure'])->toBe('warn');
});

it('counts words in neighbouring elements separately and treats www links as internal', function () {
    [, $report] = inspectHtml('<html><body><ul><li>Home</li><li>About</li></ul><a href="https://www.acme.test/a">Alpha</a><a href="https://other.test/">Beta</a><a href="../b?x=1#y">Gamma</a></body></html>', [], 'https://acme.test/docs/page');

    expect($report['summary']['words'])->toBe(5)
        ->and($report['internal_links'])->toBe(['https://www.acme.test/a', 'https://acme.test/b?x=1'])
        ->and(collect($report['checks'])->firstWhere('id', 'links')['detail'])->toStartWith('2 internal and 1 external');
});

it('reads pages in older encodings and survives broken bytes', function () {
    [, $latin] = inspectHtml(mb_convert_encoding('<html><head><title>Café à Genève</title></head></html>', 'Windows-1252', 'UTF-8'), ['content-type' => 'text/html; charset=iso-8859-1']);
    [, $broken] = inspectHtml("<html><head><title>Ok\xFF\x00 title</title></head></html>");

    expect($latin['summary']['title'])->toBe('Café à Genève')
        ->and(json_encode($broken))->toBeString()
        ->and($broken['summary']['title'])->toContain('title')->not->toContain("\0");
});

it('reads robots.txt the way crawlers do', function () {
    $robots = new RobotsTxt("User-agent: GPTBot\nUser-agent: *\nDisallow: /admin\nAllow: /admin/help\nDisallow: /*.php$\n\nUser-agent: AcmeBot\nDisallow: /secret\nSitemap: https://acme.test/s.xml");

    expect($robots->allows('/'))->toBeTrue()
        ->and($robots->allows('/admin/users'))->toBeFalse()
        ->and($robots->allows('/admin/help/me'))->toBeTrue()
        ->and($robots->allows('/x/index.php'))->toBeFalse()
        ->and($robots->allows('/x/index.php?a=1'))->toBeTrue()
        // Our own group replaces the general one.
        ->and($robots->allows('/admin', 'AcmeBot'))->toBeTrue()
        ->and($robots->allows('/secret', 'AcmeBot'))->toBeFalse()
        ->and($robots->sitemaps())->toBe(['https://acme.test/s.xml'])
        ->and((new RobotsTxt("User-agent: *\nDisallow:"))->allows('/anything'))->toBeTrue()
        ->and((new RobotsTxt("User-agent: a\nUser-agent: *\nDisallow: /"))->allows('/'))->toBeFalse();
});

it('resolves links against the page they are on', function (string $href, ?string $expected) {
    expect(SiteUrl::resolve($href, 'https://acme.test/docs/start?x=1'))->toBe($expected);
})->with([
    ['intro', 'https://acme.test/docs/intro'], ['../b/./c/', 'https://acme.test/b/c/'], ['/a#top', 'https://acme.test/a'],
    ['?p=2', 'https://acme.test/docs/start?p=2'], ['//cdn.test/x', 'https://cdn.test/x'], ['#top', 'https://acme.test/docs/start?x=1'],
    ['javascript:alert(1)', null], ['mailto:a@b.c', null], ['../../../../x', 'https://acme.test/x'],
]);
