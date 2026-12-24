<?php

use Inertia\Ssr\Gateway;
use Inertia\Ssr\Response as SsrResponse;

it('gives pages without their own SEO data a title and description of their own', function (string $path, string $title) {
    $html = $this->get($path)->assertOk()->getContent();

    expect(html_entity_decode($html))->toContain("<title inertia>{$title}")
        ->and(preg_match('/<meta inertia="description" name="description" content="([^"]+)"/', $html, $m))->toBe(1)
        ->and(html_entity_decode($m[1]))->toBe(collect(config('page_seo'))->firstWhere('title', $title)['description']);
})->with([
    ['/tools/seo-checker', 'Free SEO Checker: audit any page'],
    ['/tools', 'Free website tools'],
    ['/contact', 'Contact us: questions and feedback'],
    ['/login', 'Log in'],
]);

it('keeps the server titles equal to the titles the pages set themselves', function () {
    foreach (config('page_seo') as $component => $text) {
        $source = (string) file_get_contents(resource_path("js/Pages/{$component}.tsx"));
        if (preg_match('/<Head title="([^"]+)"/', $source, $m)) {
            expect(html_entity_decode($m[1]))->toBe($text['title'], $component);
        }
        expect(mb_strlen($text['description'] ?? ''))->toBeLessThanOrEqual(160, $component)
            ->and(mb_strlen($text['title'] ?? ''))->toBeLessThanOrEqual(60, $component);
    }
});

it('prints each head tag once when the page is rendered on the server', function () {
    app()->instance(Gateway::class, new class implements Gateway
    {
        public function dispatch(array $page): ?SsrResponse
        {
            return new SsrResponse(
                '<title inertia>'.$page['props']['seo_meta']['title'].'</title><link rel="canonical" href="'.$page['props']['seo_meta']['canonical'].'" inertia="canonical">',
                '<div id="app"><h1>Rendered</h1></div>',
            );
        }
    });

    $html = $this->get('/tools')->assertOk()->assertSee('<h1>Rendered</h1>', false)->getContent();

    expect(substr_count($html, '<title'))->toBe(1)
        ->and(substr_count($html, 'rel="canonical"'))->toBe(1)
        ->and(substr_count($html, 'rel="icon"'))->toBe(1);
});

it('falls back to the plain head tags when the renderer is off or down', function () {
    $html = $this->get('/tools')->assertOk()->getContent();

    expect(substr_count($html, '<title'))->toBe(1)->and(substr_count($html, 'rel="canonical"'))->toBe(1);
});
