<?php

namespace App\Domain\Extraction\Services;

use RuntimeException;

/** The concurrency store (Redis) could not be reached. Callers must treat it as "release the job back to the queue". */
class ConcurrencyUnavailable extends RuntimeException {}
