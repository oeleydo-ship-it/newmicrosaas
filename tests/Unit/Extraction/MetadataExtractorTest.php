<?php

use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Services\MetadataExtractor;

function siteFixture(string $name): string
{
    return file_get_contents(base_path("tests/fixtures/sites/{$name}.html"));
}

function metaOf(string $html, string $url = 'https://acme.test/start/page'): ExtractedMetadata
{
    return app(MetadataExtractor::class)->extract($html, $url);
}

it('extracts OG, JSON-LD and basics with source and confidence', function () {
    $m = metaOf(siteFixture('full'));

    expect($m->title->value)->toBe('Acme Notes – The fastest way to take notes')
        ->and($m->title->source)->toBe('title')
        ->and($m->name->value)->toBe('Acme Notes')
        ->and($m->name->source)->toBe('og:site_name')
        ->and($m->name->confidence)->toBe(0.9)
        ->and($m->description->value)->toBe('Acme Notes is a fast note-taking app for teams.')
        ->and($m->description->source)->toBe('meta:description')
        ->and($m->canonical->value)->toBe('https://acme.test/home')
        ->and($m->lang->value)->toBe('en-GB')
        ->and($m->favicon->value)->toBe('https://acme.test/favicon.png')
        ->and($m->logo->value)->toBe('https://acme.test/logo.svg')
        ->and($m->logo->source)->toBe('jsonld:logo')
        ->and($m->ogImage->value)->toBe('https://acme.test/img/og.png')
        ->and($m->ogType->value)->toBe('website')
        ->and($m->twitterCard->value)->toBe('summary_large_image');
});

it('uses the JSON-LD organization name when og:site_name is absent and ignores malformed JSON-LD', function () {
    $html = '<html><head><title>Home | Foo</title><script type="application/ld+json">{"@graph":[{"@type":"Organization","name":"Foo Inc"}]}</script>'
        .'<script type="application/ld+json">{oops</script></head></html>';
    $m = metaOf($html);

    expect($m->name->value)->toBe('Foo Inc')->and($m->name->source)->toBe('jsonld:name');
});

it('falls back to a title segment for the name guess', function () {
    $m = metaOf('<html><head><title>Foo – the best thing</title></head></html>');
    expect($m->name->value)->toBe('Foo')->and($m->name->source)->toBe('title:segment')->and($m->name->confidence)->toBe(0.5);
});

it('returns null with zero confidence for missing fields', function () {
    $m = metaOf(siteFixture('minimal'));

    expect($m->description->value)->toBeNull()
        ->and($m->description->confidence)->toBe(0.0)
        ->and($m->description->source)->toBe('missing')
        ->and($m->canonical->value)->toBeNull()
        ->and($m->favicon->value)->toBeNull()
        ->and($m->socialLinks)->toBe([]);
});

it('collects deduped http(s) social links and drops javascript:/data:/share URLs', function () {
    $m = metaOf(siteFixture('full'));
    $byPlatform = collect($m->socialLinks)->groupBy('platform');

    expect($m->socialLinks)->toBeArray()
        ->and(count($m->socialLinks))->toBeLessThanOrEqual(10)
        ->and($byPlatform->keys()->all())->toContain('twitter', 'github', 'linkedin', 'youtube', 'discord', 'producthunt', 'mastodon', 'facebook', 'instagram')
        ->and($byPlatform['twitter'])->toHaveCount(1)
        ->and(collect($m->socialLinks)->pluck('url')->filter(fn ($u) => ! preg_match('#^https?://#', $u)))->toBeEmpty()
        ->and(collect($m->socialLinks)->pluck('url')->implode(' '))->not->toContain('intent');
});

it('rejects non-http canonical and logo URLs', function () {
    $html = '<html><head><link rel="canonical" href="javascript:alert(1)"><link rel="icon" href="data:image/png;base64,AAA">'
        .'<script type="application/ld+json">{"@type":"Organization","name":"X","logo":"data:image/png;base64,AAAA"}</script></head></html>';
    $m = metaOf($html);

    expect($m->canonical->value)->toBeNull()->and($m->favicon->value)->toBeNull()->and($m->logo->value)->toBeNull();
});

it('handles non-UTF8 pages and invalid bytes', function () {
    $latin = metaOf(siteFixture('latin1'));
    expect($latin->title->value)->toBe('Café Notes');

    $bad = metaOf(siteFixture('badbytes'));
    expect(mb_check_encoding((string) $bad->title->value, 'UTF-8'))->toBeTrue()
        ->and($bad->title->value)->toContain('Bad');
});

it('survives empty and non-HTML bodies', function () {
    expect(metaOf('')->title->value)->toBeNull()
        ->and(metaOf("\x00\x01\x02 not html")->description->value)->toBeNull()
        ->and(metaOf('   ')->name->value)->toBeNull();
});

it('caps huge pages', function () {
    $html = '<html><head><title>Big</title></head><body>'.str_repeat('<a href="https://twitter.com/u">x</a><div>'.str_repeat('y', 100).'</div>', 40000).'</body></html>';
    $t = microtime(true);
    $m = metaOf($html);

    expect($m->title->value)->toBe('Big')->and(count($m->socialLinks))->toBeLessThanOrEqual(10)->and(microtime(true) - $t)->toBeLessThan(10);
});
