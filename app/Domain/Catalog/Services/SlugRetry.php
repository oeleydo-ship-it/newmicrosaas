<?php

namespace App\Domain\Catalog\Services;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Slug generation is check-then-insert, so two concurrent creates can pick the same free slug and the
 * loser hits the unique index. This re-runs the whole attempt (which must regenerate the slug) up to
 * MAX_ATTEMPTS times. Each attempt should open its own DB::transaction so a failed insert rolls back to a
 * savepoint instead of poisoning the surrounding transaction.
 */
class SlugRetry
{
    public const MAX_ATTEMPTS = 3;

    /**
     * @template T
     *
     * @param  Closure(): T  $attempt
     * @param  bool  $regenerates  false when the caller supplied the slug: retrying cannot help, fail at once.
     * @return T
     *
     * @throws ValidationException when the slug stays taken
     */
    public static function run(Closure $attempt, bool $regenerates = true): mixed
    {
        $max = $regenerates ? self::MAX_ATTEMPTS : 1;

        for ($i = 1; ; $i++) {
            try {
                return $attempt();
            } catch (UniqueConstraintViolationException $e) {
                if (! preg_match('/\b(products|categories|tags)_slug_unique\b/', $e->getMessage())) {
                    throw $e;
                }
                if ($i >= $max) {
                    throw ValidationException::withMessages(['slug' => 'That slug is already taken.']);
                }
            }
        }
    }
}
