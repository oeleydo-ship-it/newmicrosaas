<?php

use App\Domain\Extraction\Data\ExtractedContent;
use App\Domain\Extraction\Services\ContentExtractor;

function contentOf(string $html): ExtractedContent
{
    return app(ContentExtractor::class)->extract($html);
}

it('extracts headings, visible text, pricing mentions and feature-like items', function () {
    $c = contentOf(file_get_contents(base_path('tests/fixtures/sites/full.html')));

    expect($c->mainHeading)->toBe('Take notes faster')
        ->and($c->headings)->toContain('Why Acme', 'Sync everywhere', 'Pricing')
        ->and($c->text)->toContain('Acme Notes helps teams capture ideas.')
        ->and($c->text)->not->toContain('HIDDEN SECRET')
        ->and($c->text)->not->toContain('ALSO HIDDEN')
        ->and($c->text)->not->toContain('SCRIPTTEXT')
        ->and($c->text)->not->toContain('COMMENTTEXT')
        ->and($c->pricingSnippets)->toContain('Starts at $9 per month per user.')
        ->and($c->features)->toContain('Real-time collaboration across devices', 'Markdown support with live preview')
        ->and($c->features)->not->toContain('Home page navigation item')
        ->and($c->hasPricingEvidence())->toBeTrue();
});

it('reports no pricing evidence when nothing explicit is on the page', function () {
    $c = contentOf('<html><body><h1>Tool</h1><p>We build things.</p></body></html>');
    expect($c->pricingSnippets)->toBe([])->and($c->hasPricingEvidence())->toBeFalse();
});

it('caps text, headings, snippets and features', function () {
    $html = '<html><body>'.str_repeat('<h2>Heading</h2>', 5).implode('', array_map(fn ($i) => "<h3>H $i</h3>", range(1, 40)))
        .str_repeat('<p>'.str_repeat('word ', 200).'</p>', 100)
        .implode('', array_map(fn ($i) => "<p>Plan $i costs \${$i} per month</p>", range(1, 30)))
        .'<ul>'.implode('', array_map(fn ($i) => "<li>Feature number $i is quite capable</li>", range(1, 40))).'</ul></body></html>';
    $c = contentOf($html);

    expect(mb_strlen($c->text))->toBeLessThanOrEqual(8000)
        ->and(count($c->headings))->toBeLessThanOrEqual(20)
        ->and(count($c->pricingSnippets))->toBeLessThanOrEqual(10)
        ->and(count($c->features))->toBeLessThanOrEqual(15);
});

it('handles empty and garbage bodies', function () {
    expect(contentOf('')->text)->toBe('')
        ->and(contentOf("\x00\xff garbage")->mainHeading)->toBeNull();
});

it('does not treat a nav "Pricing" link or unrelated "Free shipping" copy as pricing evidence', function (string $html) {
    $c = contentOf($html);
    expect($c->pricingSnippets)->toBe([])->and($c->hasPricingEvidence())->toBeFalse();
})->with([
    'nav link' => ['<html><body><nav><a href="/p">Pricing</a></nav><h1>Tool</h1></body></html>'],
    'free shipping' => ['<html><body><h1>Shop</h1><p>Free shipping on all gadgets we sell</p></body></html>'],
    'footer cost mention' => ['<html><body><h1>Tool</h1><footer><p>Plans from $5 per month</p></footer></body></html>'],
    'feel free' => ['<html><body><p>Feel free to reach out and say hello</p></body></html>'],
]);

it('still recognizes explicit pricing evidence', function (string $line) {
    expect(contentOf("<html><body><p>{$line}</p></body></html>")->pricingSnippets)->toBe([$line]);
})->with(['$19 a month', 'Only €9/mo', 'From 19 USD', 'Free plan for small teams', 'Free trial for 14 days', 'Forever free', '$5 per user', 'Contact sales for a quote', 'Starting at nine dollars']);
