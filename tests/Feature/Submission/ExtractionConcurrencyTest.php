<?php

use App\Domain\Extraction\Services\ExtractionConcurrency;
use Illuminate\Support\Carbon;

beforeEach(function () {
    config([
        'submission.max_concurrent_extractions' => 2,
        'submission.concurrency_store' => 'array',
        'submission.slot_ttl' => 300,
    ]);
    Cache::store('array')->flush();
});

test('caps simultaneous extractions at the configured maximum', function () {
    $c = app(ExtractionConcurrency::class);

    expect($c->acquire(1))->toBeTrue()
        ->and($c->acquire(2))->toBeTrue()
        ->and($c->acquire(3))->toBeFalse()
        ->and($c->inUse())->toBe(2);
});

test('acquire is idempotent for a holder and release frees its slot', function () {
    $c = app(ExtractionConcurrency::class);
    $c->acquire(1);
    $c->acquire(2);

    expect($c->acquire(1))->toBeTrue()->and($c->inUse())->toBe(2);

    $c->release(1);
    expect($c->inUse())->toBe(1)->and($c->acquire(3))->toBeTrue();

    $c->release(99); // not a holder: no effect
    expect($c->inUse())->toBe(2);
});

test('a crashed worker cannot hold a slot past the TTL', function () {
    $c = app(ExtractionConcurrency::class);
    $c->acquire(1);
    $c->acquire(2);
    expect($c->acquire(3))->toBeFalse();

    Carbon::setTestNow(now()->addSeconds(301));
    expect($c->acquire(3))->toBeTrue();
    Carbon::setTestNow();
});

test('the limit follows configuration', function () {
    config(['submission.max_concurrent_extractions' => 1]);
    $c = app(ExtractionConcurrency::class);
    expect($c->acquire(1))->toBeTrue()->and($c->acquire(2))->toBeFalse();
});

test('default cap is five', function () {
    expect((require config_path('submission.php'))['max_concurrent_extractions'])->toBe(5);
});
