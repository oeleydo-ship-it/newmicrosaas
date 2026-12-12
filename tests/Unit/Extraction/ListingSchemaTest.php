<?php

use App\Domain\Extraction\Exceptions\InvalidAiOutputException;
use App\Domain\Extraction\Schema\ListingSchema;

function validListing(array $over = []): array
{
    return array_merge([
        'name' => 'Acme Notes',
        'tagline' => 'Notes, fast',
        'short_description' => 'A fast note app.',
        'long_description' => 'A fast note app for teams.',
        'primary_category' => 'Productivity',
        'secondary_categories' => ['AI Tools'],
        'tags' => ['Notes', 'Teams'],
        'features' => ['Sync'],
        'target_audience' => ['Teams'],
        'use_cases' => ['Meetings'],
        'product_type' => 'saas',
        'pricing_model' => 'unknown',
        'seo_title' => 'Acme Notes',
        'seo_description' => 'Fast notes.',
        'alternatives_search_terms' => ['notion alternative'],
    ], $over);
}

it('accepts a valid listing and normalizes tags', function () {
    $l = (new ListingSchema)->validate(validListing());

    expect($l->name)->toBe('Acme Notes')->and($l->tags)->toBe(['notes', 'teams'])->and($l->productType)->toBe('saas')
        ->and($l->toArray())->toHaveKeys(['name', 'tagline', 'tags', 'pricing_model', 'alternatives_search_terms']);
});

it('drops unknown keys', function () {
    $l = (new ListingSchema)->validate(validListing(['evil' => 'x', 'is_verified' => true, 'owner_id' => 1]));
    expect(array_keys($l->toArray()))->not->toContain('evil', 'is_verified', 'owner_id');
});

it('rejects a missing or empty name', function (array $data) {
    expect(fn () => (new ListingSchema)->validate($data))->toThrow(InvalidAiOutputException::class);
})->with([
    'missing' => [(function () {
        $d = validListing();
        unset($d['name']);

        return $d;
    })()],
    'blank' => [validListing(['name' => '   '])],
    'null' => [validListing(['name' => null])],
    'array' => [validListing(['name' => ['x']])],
]);

it('rejects over-long strings and oversized arrays instead of truncating', function (string $key, mixed $value) {
    expect(fn () => (new ListingSchema)->validate(validListing([$key => $value])))->toThrow(InvalidAiOutputException::class);
})->with([
    'name' => ['name', str_repeat('a', 121)],
    'tagline' => ['tagline', str_repeat('a', 161)],
    'short' => ['short_description', str_repeat('a', 301)],
    'long' => ['long_description', str_repeat('a', 3001)],
    'seo_title' => ['seo_title', str_repeat('a', 71)],
    'seo_desc' => ['seo_description', str_repeat('a', 171)],
    'tag too long' => ['tags', [str_repeat('a', 31)]],
    'too many tags' => ['tags', array_map(fn ($i) => "t$i", range(1, 11))],
    'feature too long' => ['features', [str_repeat('a', 141)]],
    'too many secondary' => ['secondary_categories', ['a', 'b', 'c', 'd']],
    'bad type' => ['product_type', 'spaceship'],
    'bad pricing' => ['pricing_model', 'whatever'],
    'string where array' => ['features', 'not-an-array'],
]);

it('strips HTML tags and control characters but trims whitespace', function () {
    $l = (new ListingSchema)->validate(validListing(['name' => "  <b>Acme</b>\x00 <script>alert(1)</script>Notes  ", 'tagline' => '<img src=x onerror=alert(1)>Hi']));
    expect($l->name)->toBe('Acme alert(1)Notes')->and($l->tagline)->toBe('Hi');
});

it('turns missing optional values into null / unknown / empty arrays', function () {
    $l = (new ListingSchema)->validate(['name' => 'Only Name']);

    expect($l->tagline)->toBeNull()->and($l->primaryCategory)->toBeNull()->and($l->tags)->toBe([])
        ->and($l->productType)->toBe('unknown')->and($l->pricingModel)->toBe('unknown');
});

it('forces pricing_model to unknown without pricing evidence', function () {
    $schema = new ListingSchema;
    expect($schema->validate(validListing(['pricing_model' => 'paid']))->pricingModel)->toBe('unknown')
        ->and($schema->validate(validListing(['pricing_model' => 'paid']), hasPricingEvidence: true)->pricingModel)->toBe('paid');
});

it('exposes a strict json schema for the model', function () {
    $s = (new ListingSchema)->jsonSchema(['AI Tools', 'Design']);

    expect($s['additionalProperties'])->toBeFalse()
        ->and($s['required'])->toContain('name', 'pricing_model')
        ->and($s['properties']['primary_category']['enum'])->toBe(['AI Tools', 'Design', null]);
});
