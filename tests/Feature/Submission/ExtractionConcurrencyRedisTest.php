<?php

use App\Domain\Extraction\Services\ExtractionConcurrency;
use Illuminate\Support\Facades\Redis;

/*
 * Real-Redis tests. Excluded from the default run; execute with:  php artisan test --group=redis
 * They use a dedicated key prefix and delete it afterwards.
 */
pest()->group('redis');

const REDIS_TEST_PREFIX = 'extraction-test';

beforeEach(function () {
    config([
        'submission.concurrency_store' => 'redis',
        'submission.redis_prefix' => REDIS_TEST_PREFIX,
        'submission.max_concurrent_extractions' => 2,
        'submission.slot_ttl' => 60,
    ]);
    Redis::connection('default')->del(REDIS_TEST_PREFIX.':leases');
});

afterEach(fn () => Redis::connection('default')->del(REDIS_TEST_PREFIX.':leases'));

test('the cap is enforced and release frees a slot (one Lua round trip each)', function () {
    $c = new ExtractionConcurrency;

    expect($c->acquire(1))->toBeTrue()->and($c->acquire(2))->toBeTrue()->and($c->acquire(3))->toBeFalse()
        ->and($c->inUse())->toBe(2);

    $c->release(1);
    expect($c->inUse())->toBe(1)->and($c->acquire(3))->toBeTrue();
});

test('re-acquiring the same submission is idempotent and does not use a second slot', function () {
    $c = new ExtractionConcurrency;
    $c->acquire(1);

    expect((new ExtractionConcurrency)->acquire(1))->toBeTrue()->and($c->inUse())->toBe(1);
});

test('a lease expires after its TTL', function () {
    config(['submission.slot_ttl' => 1]);
    $c = new ExtractionConcurrency;
    $c->acquire(1);
    $c->acquire(2);
    expect($c->acquire(3))->toBeFalse();

    usleep(1_300_000);

    expect($c->inUse())->toBe(0)->and($c->acquire(3))->toBeTrue();
});

test('a late release of an expired lease does not free the new holder', function () {
    config(['submission.slot_ttl' => 1, 'submission.max_concurrent_extractions' => 1]);
    $old = new ExtractionConcurrency;
    $old->acquire(1);

    usleep(1_300_000);
    config(['submission.slot_ttl' => 60]);
    $new = new ExtractionConcurrency;
    expect($new->acquire(2))->toBeTrue();

    $old->release(1); // stale holder wakes up and releases

    expect($new->inUse())->toBe(1)->and((new ExtractionConcurrency)->acquire(3))->toBeFalse();

    // even the same submission id with a different (expired and replaced) token cannot be freed by the old instance
    $new->release(2);
    expect($new->inUse())->toBe(0);
});

test('parallel processes cannot exceed the cap', function () {
    $procs = [];
    for ($id = 1; $id <= 8; $id++) {
        $cmd = [PHP_BINARY, base_path('tests/Support/redis_acquire.php'), (string) $id, '3', REDIS_TEST_PREFIX];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
        $procs[] = [$proc, $pipes];
    }

    $granted = 0;
    $denied = 0;
    foreach ($procs as [$proc, $pipes]) {
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        $granted += str_contains($out, 'GRANTED') ? 1 : 0;
        $denied += str_contains($out, 'DENIED') ? 1 : 0;
    }

    expect($granted)->toBe(3)->and($denied)->toBe(5)
        ->and((int) Redis::connection('default')->zcard(REDIS_TEST_PREFIX.':leases'))->toBe(3);
});
