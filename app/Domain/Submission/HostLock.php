<?php

namespace App\Domain\Submission;

use Illuminate\Support\Facades\DB;

/**
 * Transaction-scoped Postgres advisory lock keyed on a product host. Taken BEFORE the duplicate check when a listing is
 * created, so two users submitting the same host serialize: the second one's DuplicateDetector runs after the first
 * commit and sees its product. Released automatically at commit/rollback. Must be called inside a transaction.
 */
final class HostLock
{
    public const PREFIX = 'product-host:';

    public static function acquire(string $hostKey): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [self::PREFIX.$hostKey]);
    }
}
