<?php

use App\Domain\Extraction\Schema\ListingLimitsExporter;
use App\Domain\Extraction\Schema\ListingSchema;
use App\Http\Requests\Submission\ListingEditRequest;

test('the generated TypeScript limits file matches ListingSchema (run php artisan listing:export-limits if this fails)', function () {
    $file = (string) file_get_contents(base_path(ListingLimitsExporter::PATH));

    expect(str_replace("\r\n", "\n", $file))->toBe(str_replace("\r\n", "\n", ListingLimitsExporter::render()));
});

test('the preview FormRequest rules use exactly the ListingSchema limits', function () {
    $rules = (new ListingEditRequest)->rules();
    $l = ListingSchema::limits();

    expect($rules['name'])->toContain('max:'.$l['name'])
        ->and($rules['tagline'])->toContain('max:'.$l['tagline'])
        ->and($rules['description'])->toContain('max:'.$l['description'])
        ->and($rules['tags'])->toContain('max:'.$l['tags']['maxItems'])
        ->and($rules['tags.*'])->toContain('max:'.$l['tags']['maxLength'])
        ->and($rules['features'])->toContain('max:'.$l['features']['maxItems'])
        ->and($rules['features.*'])->toContain('max:'.$l['features']['maxLength'])
        ->and($rules['categories'])->toContain('max:'.$l['categories']['maxItems'])
        ->and($rules['links'])->toContain('max:'.$l['links']['maxItems']);
});

test('the limits are the values ListingSchema itself enforces', function () {
    $schema = new ListingSchema;
    $l = ListingSchema::limits();

    // One over the limit is rejected by the schema, exactly at the limit is accepted.
    expect(fn () => $schema->validate(['name' => str_repeat('a', $l['name'])]))->not->toThrow(\Throwable::class);
    expect(fn () => $schema->validate(['name' => str_repeat('a', $l['name'] + 1)]))->toThrow(\App\Domain\Extraction\Exceptions\InvalidAiOutputException::class);
    expect(fn () => $schema->validate(['name' => 'x', 'tagline' => str_repeat('a', $l['tagline'] + 1)]))->toThrow(\App\Domain\Extraction\Exceptions\InvalidAiOutputException::class);
    expect(fn () => $schema->validate(['name' => 'x', 'long_description' => str_repeat('a', $l['description'] + 1)]))->toThrow(\App\Domain\Extraction\Exceptions\InvalidAiOutputException::class);
    expect(fn () => $schema->validate(['name' => 'x', 'tags' => array_map(fn ($i) => "t{$i}", range(1, $l['tags']['maxItems'] + 1))]))->toThrow(\App\Domain\Extraction\Exceptions\InvalidAiOutputException::class);
    expect(fn () => $schema->validate(['name' => 'x', 'features' => array_map(fn ($i) => "f{$i}", range(1, $l['features']['maxItems'] + 1))]))->toThrow(\App\Domain\Extraction\Exceptions\InvalidAiOutputException::class);
});
