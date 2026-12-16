<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\Review;
use App\Models\User;
use App\Support\Security\PlainTextSanitizer;

it('escapes script tags in product descriptions and reviews so raw <script> never reaches HTML', function () {
    $payload = '<script>alert("xss")</script>Legit description text.';
    $product = Product::factory()->published()->create([
        'name' => 'SafeProduct',
        'slug' => 'safe-product',
        'description' => $payload,
    ]);

    Review::create([
        'product_id' => $product->id,
        'user_id' => User::factory()->create()->id,
        'rating' => 5,
        'title' => '<script>alert(1)</script>Great',
        'body' => 'Review text with <script>alert(2)</script> inside it.',
    ]);

    $html = $this->get('/products/safe-product')->assertOk()->getContent();

    // Inertia HTML-encodes data-page and JSON-LD escapes `<` as `\u003c`, so raw `<script>alert` never appears.
    expect($html)->not->toContain('<script>alert(');
});

it('PlainTextSanitizer strips script/style blocks and HTML tags', function () {
    expect(PlainTextSanitizer::clean('<script>evil()</script><p>Hello <b>world</b></p>'))
        ->toBe('Hello world');
});
