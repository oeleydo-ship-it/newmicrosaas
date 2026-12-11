<?php

test('social login routes 404 when disabled', function (string $provider) {
    config(["services.$provider.enabled" => false]);

    $this->get("/auth/$provider/redirect")->assertNotFound();
    $this->get("/auth/$provider/callback")->assertNotFound();
})->with(['google', 'github']);

test('social flags default to off', function () {
    expect(config('services.google.enabled'))->toBeFalse()
        ->and(config('services.github.enabled'))->toBeFalse();
});
