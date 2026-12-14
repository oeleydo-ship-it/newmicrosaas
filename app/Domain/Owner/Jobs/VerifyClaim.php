<?php

namespace App\Domain\Owner\Jobs;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Models\Role;
use App\Domain\Owner\Enums\ClaimMethod;
use App\Domain\Owner\Enums\ClaimStatus;
use App\Domain\Owner\Models\ProductClaim;
use App\Domain\Owner\Models\ProductOwner;
use App\Domain\Owner\Services\DnsTxtVerifier;
use App\Domain\Owner\Services\DomainEmailVerifier;
use App\Domain\Owner\Services\FileVerifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Verifies a pending product claim off the HTTP request (queued).
 * Grants ownership and records an AuditLog entry ONLY when verification succeeds.
 */
class VerifyClaim implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $claimId) {}

    public function handle(
        DnsTxtVerifier $dnsVerifier,
        FileVerifier $fileVerifier,
        DomainEmailVerifier $emailVerifier,
    ): void {
        $claim = ProductClaim::query()->with(['product', 'user'])->find($this->claimId);
        if ($claim === null || $claim->status !== ClaimStatus::Pending) {
            return;
        }

        if ($claim->expires_at->isPast()) {
            $claim->forceFill([
                'status' => ClaimStatus::Expired,
                'failure_reason' => 'Claim token expired.',
                'last_checked_at' => now(),
            ])->save();

            return;
        }

        if ($claim->product === null || $claim->user === null) {
            return;
        }

        $result = match ($claim->method) {
            ClaimMethod::DnsTxt => $dnsVerifier->verify($claim),
            ClaimMethod::File => $fileVerifier->verify($claim),
            ClaimMethod::DomainEmail => $emailVerifier->verify($claim),
        };

        if (! $result->passed) {
            $claim->forceFill([
                'failure_reason' => $result->reason,
                'last_checked_at' => now(),
            ])->save();

            return;
        }

        DB::transaction(function () use ($claim) {
            $product = Product::query()->whereKey($claim->product_id)->lockForUpdate()->first();
            if ($product === null) {
                return;
            }

            if ($product->owner_id !== null && $product->owner_id !== $claim->user_id) {
                $claim->forceFill([
                    'status' => ClaimStatus::Rejected,
                    'failure_reason' => 'Product was already claimed by another verified owner.',
                    'last_checked_at' => now(),
                ])->save();

                return;
            }

            $now = now();
            $product->forceFill(['owner_id' => $claim->user_id])->save();

            ProductOwner::query()->updateOrCreate(
                ['product_id' => $product->id, 'user_id' => $claim->user_id],
                ['role' => 'owner', 'verified_at' => $now],
            );

            $claim->forceFill([
                'status' => ClaimStatus::Verified,
                'verified_at' => $now,
                'last_checked_at' => $now,
                'failure_reason' => null,
            ])->save();

            if (Role::query()->where('slug', Role::PRODUCT_OWNER)->exists()) {
                $claim->user->assignRole(Role::PRODUCT_OWNER);
            }

            AuditLog::record($claim->user, 'product.claim_verified', $product, [
                'claim_id' => $claim->id,
                'method' => $claim->method->value,
                'domain' => $claim->domain,
            ]);
        });
    }
}
