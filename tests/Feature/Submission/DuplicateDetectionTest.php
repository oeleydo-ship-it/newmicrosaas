<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlias;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Submission\DuplicateDetector;
use App\Domain\Submission\Models\Submission;
use App\Support\Security\UrlNormalizer;

function dupFind(string $url): ?Product
{
    return app(DuplicateDetector::class)->find((new UrlNormalizer)->normalize($url));
}

test('matches a product by host, ignoring www and scheme', function () {
    $p = Product::factory()->published()->create(['website_url' => 'https://www.acme.com/pricing?utm_source=x']);

    expect(dupFind('https://acme.com')?->id)->toBe($p->id)
        ->and(dupFind('http://www.acme.com/other/path')?->id)->toBe($p->id)
        ->and(dupFind('https://ACME.com:443/')?->id)->toBe($p->id);
});

test('matches by alias domain and by redirect destination recorded on an extraction result', function () {
    $p = Product::factory()->published()->create(['website_url' => 'https://acme.com']);
    ProductAlias::factory()->create(['product_id' => $p->id, 'domain' => 'acme.io', 'kind' => 'alias']);

    $other = Product::factory()->published()->create(['website_url' => 'https://other.com']);
    $sub = Submission::factory()->create(['product_id' => $other->id, 'domain' => 'old-other.com', 'normalized_url' => 'https://old-other.com/']);
    ExtractionResult::factory()->create(['submission_id' => $sub->id, 'fetched_final_url' => 'https://www.other-new.com/home']);

    expect(dupFind('https://www.acme.io/x')?->id)->toBe($p->id)
        ->and(dupFind('https://other-new.com')?->id)->toBe($other->id);
});

test('matches by recorded canonical url', function () {
    $p = Product::factory()->published()->create(['website_url' => 'https://acme.com']);
    $sub = Submission::factory()->create(['product_id' => $p->id, 'canonical_url' => 'https://github.com/acme/tool']);

    expect(dupFind('https://github.com/acme/tool?utm_source=x')?->id)->toBe($p->id)
        ->and(dupFind('https://github.com/acme/other'))->toBeNull();
});

test('different subdomains of shared hosting platforms are not duplicates', function () {
    Product::factory()->published()->create(['website_url' => 'https://a.github.io']);
    Product::factory()->published()->create(['website_url' => 'https://x.vercel.app/']);

    expect(dupFind('https://b.github.io'))->toBeNull()
        ->and(dupFind('https://y.vercel.app'))->toBeNull()
        ->and(dupFind('https://a.github.io/docs'))->not->toBeNull()
        ->and(dupFind('https://x.vercel.app'))->not->toBeNull();
});

test('a product whose url is a bare shared hosting suffix reserves nothing', function () {
    Product::factory()->published()->create(['website_url' => 'https://github.io']);
    expect(dupFind('https://github.io'))->toBeNull();
});

test('aliases on a shared hosting domain match the full host only', function () {
    $p = Product::factory()->published()->create(['website_url' => 'https://acme.com']);
    ProductAlias::factory()->create(['product_id' => $p->id, 'domain' => 'a.pages.dev']);

    expect(dupFind('https://a.pages.dev'))->not->toBeNull()
        ->and(dupFind('https://b.pages.dev'))->toBeNull();
});

test('path-scoped hosts like github.com only match on the same canonical url', function () {
    Product::factory()->published()->create(['website_url' => 'https://github.com/acme/tool']);

    expect(dupFind('https://github.com/other/repo'))->toBeNull()
        ->and(dupFind('https://github.com/acme/tool')?->website_url)->toBe('https://github.com/acme/tool');
});

test('ordinary subdomains differ from the apex: app.example.com is not example.com', function () {
    Product::factory()->published()->create(['website_url' => 'https://example.com']);
    Product::factory()->published()->create(['website_url' => 'https://app.other.com']);

    expect(dupFind('https://app.example.com'))->toBeNull()
        ->and(dupFind('https://other.com'))->toBeNull()
        ->and(dupFind('https://www.example.com'))->not->toBeNull();
});

test('draft, pending, rejected and soft-deleted products still reserve their host', function (ProductStatus $status) {
    Product::factory()->status($status)->create(['website_url' => 'https://reserved-'.$status->value.'.com']);
    expect(dupFind('https://reserved-'.$status->value.'.com'))->not->toBeNull();
})->with([ProductStatus::Draft, ProductStatus::Pending, ProductStatus::Rejected, ProductStatus::Suspended]);

test('soft-deleted products reserve their host', function () {
    $p = Product::factory()->published()->create(['website_url' => 'https://gone.com']);
    $p->delete();
    expect(dupFind('https://gone.com')?->id)->toBe($p->id);
});

test('a published match wins over a pending one', function () {
    Product::factory()->status(ProductStatus::Pending)->create(['website_url' => 'https://twin.com']);
    $pub = Product::factory()->published()->create(['website_url' => 'https://www.twin.com']);
    expect(dupFind('https://twin.com')?->id)->toBe($pub->id);
});

test('host is matched exactly, not by prefix or substring', function () {
    Product::factory()->published()->create(['website_url' => 'https://acme.com.evil.net']);
    Product::factory()->published()->create(['website_url' => 'https://notacme.com']);
    expect(dupFind('https://acme.com'))->toBeNull();
});
