<?php

use App\Domain\Extraction\Screenshot\HttpScreenshotCapturer;
use App\Domain\Extraction\Screenshot\NullScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotCapturer;

it('binds the null capturer by default in the testing environment', function () {
    expect(app(ScreenshotCapturer::class))->toBeInstanceOf(NullScreenshotCapturer::class);
});

it('binds the http capturer when screenshots.driver=http', function () {
    config(['screenshots.driver' => 'http', 'screenshots.service_url' => 'http://screenshot-service:3000', 'screenshots.token' => 't']);

    expect(app(ScreenshotCapturer::class))->toBeInstanceOf(HttpScreenshotCapturer::class);
});

it('falls back to the null capturer for an unknown driver', function () {
    config(['screenshots.driver' => 'bogus']);

    expect(app(ScreenshotCapturer::class))->toBeInstanceOf(NullScreenshotCapturer::class);
});
