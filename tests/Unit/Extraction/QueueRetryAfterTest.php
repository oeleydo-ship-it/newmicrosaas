<?php

use App\Domain\Extraction\Jobs\RunExtraction;

it('keeps queue retry_after above the longest job timeout so a running job is never handed to a second worker', function () {
    $timeout = (new RunExtraction(1))->timeout;

    expect($timeout)->toBeGreaterThanOrEqual(180);
    foreach (['redis', 'database'] as $connection) {
        expect(config("queue.connections.{$connection}.retry_after"))->toBeGreaterThan($timeout, "{$connection} retry_after must exceed RunExtraction::\$timeout");
    }
    expect(config('queue.connections.redis.retry_after'))->toBe(240)->and(config('queue.connections.database.retry_after'))->toBe(240);
});

it('keeps the horizon supervisor timeout at or above the job timeout', function () {
    expect(config('horizon.defaults.supervisor-1.timeout'))->toBeGreaterThanOrEqual((new RunExtraction(1))->timeout);
});
