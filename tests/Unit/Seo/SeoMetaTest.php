<?php

use App\Support\Seo\SeoMeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config(['app.url' => 'https://newmicrosaas.com']);
    URL::forceRootUrl('https://newmicrosaas.com');
    URL::forceScheme('https');
});

it('strips tracking, referral and sort parameters from canonical URLs', function (string $in, string $out) {
    expect(SeoMeta::canonicalUrl($in))->toBe($out);
})->with([
    'utm set' => ['https://newmicrosaas.com/forum/abc?utm_source=x&utm_medium=email&UTM_Campaign=y', 'https://newmicrosaas.com/forum/abc'],
    'ref and click ids' => ['https://newmicrosaas.com/products/a?ref=ph&fbclid=1&gclid=2&msclkid=3', 'https://newmicrosaas.com/products/a'],
    'sort and comment sort' => ['https://newmicrosaas.com/forum?sort=new&comments=old', 'https://newmicrosaas.com/forum'],
    'page 1 dropped' => ['https://newmicrosaas.com/forum?page=1', 'https://newmicrosaas.com/forum'],
    'page 2 kept' => ['https://newmicrosaas.com/forum?page=2&utm_source=x', 'https://newmicrosaas.com/forum?page=2'],
    'real filters kept in order' => ['https://newmicrosaas.com/products?pricing=free&utm_term=a&tag=ai', 'https://newmicrosaas.com/products?pricing=free&tag=ai'],
    'fragment dropped' => ['https://newmicrosaas.com/forum/abc#comment-4', 'https://newmicrosaas.com/forum/abc'],
    'root' => ['https://NewMicroSaaS.com/?utm_source=x', 'https://newmicrosaas.com'],
    'relative path' => ['/forum/t/general?ref=x', 'https://newmicrosaas.com/forum/t/general'],
]);

it('noindexes search, private areas, filtered and deep pages but keeps follow', function (string $uri, array $seo, string $robots) {
    expect(SeoMeta::robots($seo, Request::create($uri)))->toBe($robots);
})->with([
    'plain page' => ['/forum', [], 'index, follow'],
    'site search' => ['/search?q=notes', [], 'noindex, follow'],
    'empty site search' => ['/search', [], 'noindex, follow'],
    'forum search' => ['/forum?q=pricing', [], 'noindex, follow'],
    'page 10 still indexed' => ['/forum?page=10', [], 'index, follow'],
    'page 11' => ['/forum?page=11', [], 'noindex, follow'],
    'admin' => ['/admin/forum', [], 'noindex, follow'],
    'login' => ['/login', [], 'noindex, follow'],
    'page flag' => ['/u/jane', ['noindex' => true], 'noindex, follow'],
    'flag beats a stale robots string' => ['/categories/ai', ['noindex' => false, 'robots' => 'noindex,follow'], 'index, follow'],
    'robots string without flag' => ['/x', ['robots' => 'noindex,nofollow'], 'noindex, nofollow'],
]);

it('resolves titles, descriptions, OpenGraph, Twitter and JSON-LD from the seo prop', function () {
    $meta = app(SeoMeta::class)->forPage([
        'props' => [
            'seo' => [
                'title' => 'A thread',
                'description' => '<p>'.str_repeat('Long text ', 40).'</p>',
                'canonical' => 'https://newmicrosaas.com/forum/a-thread?utm_source=x',
                'type' => 'article',
                'image' => '/media/forum/img-0123456789abcdef.webp',
                'json_ld' => ['@context' => 'https://schema.org', '@type' => 'DiscussionForumPosting'],
                'breadcrumbs' => [['name' => 'Home', 'url' => '/'], ['name' => 'Community', 'url' => '/forum']],
            ],
            'structured_data' => ['@context' => 'https://schema.org', '@type' => 'SoftwareApplication'],
        ],
    ], Request::create('/forum/a-thread?utm_source=x'));

    expect($meta['title'])->toEndWith('— '.app(SeoMeta::class)->defaults()['site_name'])
        ->and($meta['description'])->not->toContain('<p>')
        ->and(mb_strlen($meta['description']))->toBeLessThanOrEqual(SeoMeta::DESCRIPTION_MAX)
        ->and($meta['canonical'])->toBe('https://newmicrosaas.com/forum/a-thread')
        ->and($meta['og']['og:type'])->toBe('article')
        ->and($meta['og']['og:url'])->toBe($meta['canonical'])
        ->and($meta['og']['og:image'])->toBe('https://newmicrosaas.com/media/forum/img-0123456789abcdef.webp')
        ->and($meta['twitter']['twitter:card'])->toBe('summary_large_image')
        ->and(array_column($meta['json_ld'], '@type'))->toBe(['DiscussionForumPosting', 'SoftwareApplication', 'BreadcrumbList'])
        ->and($meta['json_ld'][2]['itemListElement'][1]['item'])->toBe('https://newmicrosaas.com/forum');
});

it('falls back to site defaults and the current URL without the seo prop', function () {
    $meta = app(SeoMeta::class)->forPage(['props' => []], Request::create('https://newmicrosaas.com/tools?ref=nav'));

    expect($meta['canonical'])->toBe('https://newmicrosaas.com/tools')
        ->and($meta['robots'])->toBe('index, follow')
        ->and($meta['title'])->not->toBe('')
        ->and($meta['json_ld'])->toBe([]);
});

it('encodes JSON-LD so user text cannot close the script tag', function () {
    $json = SeoMeta::encodeJsonLd(['text' => '</script><script>alert(1)</script>']);

    expect($json)->not->toContain('</script>')->and(json_decode($json, true)['text'])->toBe('</script><script>alert(1)</script>');
});

it('does not add the site name when the title already has it in another spelling', function () {
    expect(SeoMeta::withSiteName('New Micro Saas — Discover the Best Tools', 'NewMicroSaaS'))->toBe('New Micro Saas — Discover the Best Tools')
        ->and(SeoMeta::withSiteName('Pricing', 'NewMicroSaaS'))->toBe('Pricing — NewMicroSaaS')
        ->and(SeoMeta::withSiteName('', 'NewMicroSaaS'))->toBe('NewMicroSaaS');
});
