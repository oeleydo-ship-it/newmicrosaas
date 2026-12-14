<?php

namespace App\Domain\Owner\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Owner\Models\ProductEditRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Applies owner edits to a product:
 * - Non-significant fields (`tagline`, `description`, `pricing_model`, `product_type`) publish immediately.
 * - Significant fields (`name`, `website_url`) are routed to `product_edit_requests` for moderator review
 *   and do NOT overwrite the live listing until approved.
 */
final class UpdateOwnedProduct
{
    /** @var list<string> */
    public const SIGNIFICANT_FIELDS = ['name', 'website_url'];

    /** @var list<string> */
    public const IMMEDIATE_FIELDS = ['tagline', 'description', 'pricing_model', 'product_type'];

    /**
     * @param  array<string, mixed>  $data
     * @return array{immediate_applied: bool, moderation_required: bool, edit_request_id: ?int}
     */
    public function handle(User $owner, Product $product, array $data): array
    {
        $immediate = [];
        foreach (self::IMMEDIATE_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $val = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
                if ($val !== $product->getAttribute($field)) {
                    $immediate[$field] = $val;
                }
            }
        }

        $significant = [];
        foreach (self::SIGNIFICANT_FIELDS as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field])) {
                $val = trim($data[$field]);
                if ($val !== '' && $val !== (string) $product->getAttribute($field)) {
                    $significant[$field] = $val;
                }
            }
        }

        $editRequestId = null;

        DB::transaction(function () use ($owner, $product, $immediate, $significant, &$editRequestId) {
            if ($immediate !== []) {
                $product->forceFill($immediate)->save();
                HomeFeed::forget();
                AuditLog::record($owner, 'product.owner_updated', $product, ['fields' => array_keys($immediate)]);
            }

            if ($significant !== []) {
                $req = ProductEditRequest::query()->create([
                    'product_id' => $product->id,
                    'user_id' => $owner->id,
                    'status' => 'pending',
                    'proposed_changes' => $significant,
                ]);
                $editRequestId = $req->id;
                AuditLog::record($owner, 'product.edit_requested', $product, [
                    'edit_request_id' => $req->id,
                    'fields' => array_keys($significant),
                ]);
            }
        });

        return [
            'immediate_applied' => $immediate !== [],
            'moderation_required' => $significant !== [],
            'edit_request_id' => $editRequestId,
        ];
    }
}
