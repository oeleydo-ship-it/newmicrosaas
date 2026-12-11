<?php

use App\Domain\Catalog\Services\SlugGenerator;

it('slugifies a name', function () {
    expect((new SlugGenerator)->generate('Hello World!', fn () => false))->toBe('hello-world');
});

it('appends a numeric suffix on collision', function () {
    $taken = ['foo', 'foo-2'];
    $slug = (new SlugGenerator)->generate('Foo', fn (string $c) => in_array($c, $taken, true));

    expect($slug)->toBe('foo-3');
});

it('falls back to a placeholder for names with no slug-able characters', function () {
    expect((new SlugGenerator)->generate('!!!', fn () => false))->toBe('item');
});

it('keeps slugs within the column length including the suffix', function () {
    $slug = (new SlugGenerator)->generate(str_repeat('a', 400), fn (string $c) => $c === str_repeat('a', 200));

    expect(strlen($slug))->toBeLessThanOrEqual(255)->and($slug)->toEndWith('-2');
});
