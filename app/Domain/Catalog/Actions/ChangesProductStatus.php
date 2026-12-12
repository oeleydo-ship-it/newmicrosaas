<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared status-transition plumbing. The row is locked, the transition is checked against the action's
 * FROM table, the status is changed through a model save() (so Scout and the HomeFeed observer fire) and
 * an AuditLog row is written - all in one transaction. Never a mass update.
 */
trait ChangesProductStatus
{
    /**
     * @param  list<ProductStatus>  $from
     * @param  array<string, mixed>  $meta
     */
    protected function transition(User $actor, Product $product, string $auditAction, array $from, ProductStatus $to, array $meta = []): Product
    {
        return DB::transaction(function () use ($actor, $product, $auditAction, $from, $to, $meta) {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->getKey());

            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages([
                    'status' => sprintf(
                        'A %s product cannot be moved to %s (allowed from: %s).',
                        $locked->status->value,
                        $to->value,
                        implode(', ', array_map(fn (ProductStatus $s) => $s->value, $from)),
                    ),
                ]);
            }

            $before = $locked->status;
            $locked->status = $to;
            if ($to === ProductStatus::Published && $locked->published_at === null) {
                $locked->published_at = now();
            }
            $locked->save();

            AuditLog::record($actor, $auditAction, $locked, ['from' => $before->value, 'to' => $to->value] + $meta);

            // Observer already flushed; flush again once committed so a concurrent reader can't re-cache stale data.
            DB::afterCommit(fn () => HomeFeed::forget());

            $product->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    protected function cleanReason(?string $reason): string
    {
        $reason = trim((string) $reason);
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'A reason is required (max 1000 characters).']);
        }

        return $reason;
    }
}
