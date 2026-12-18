<?php

use App\Domain\Catalog\Presenters\ProductCardPresenter;

it('serves bundled brand logos and absolute URLs as-is', function () {
    expect(ProductCardPresenter::logoUrl('/brand-logos/notion.png'))->toBe('/brand-logos/notion.png')
        ->and(ProductCardPresenter::logoUrl('https://cdn.example.com/logo.png'))->toBe('https://cdn.example.com/logo.png');
});

it('keeps mapping stored logos to their media routes', function () {
    expect(ProductCardPresenter::logoUrl(null))->toBeNull()
        ->and(ProductCardPresenter::logoUrl('products/7/logo-abc.webp'))->toBe('/media/products/7/logo-abc.webp')
        ->and(ProductCardPresenter::logoUrl('logos/x.png'))->toBe('/storage/logos/x.png');
});
