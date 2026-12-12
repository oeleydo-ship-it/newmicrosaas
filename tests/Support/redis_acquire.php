<?php

use App\Domain\Extraction\Services\ExtractionConcurrency;
use Illuminate\Contracts\Console\Kernel;

// Child process for the real-Redis concurrency test: php redis_acquire.php <submissionId> <max> <prefix>
require __DIR__.'/../../vendor/autoload.php';

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'submission.concurrency_store' => 'redis',
    'submission.max_concurrent_extractions' => (int) $argv[2],
    'submission.redis_prefix' => $argv[3],
    'submission.slot_ttl' => 60,
]);

echo app(ExtractionConcurrency::class)->acquire((int) $argv[1]) ? 'GRANTED' : 'DENIED';
