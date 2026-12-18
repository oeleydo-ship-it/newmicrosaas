<?php

namespace App\Domain\Tools\Models;

use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Scheduled re-audits of one listing's website (interval from the owner's plan). */
#[Fillable(['product_id', 'user_id', 'enabled', 'last_score', 'last_audited_at', 'next_audit_at'])]
class SeoMonitor extends Model
{
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'last_audited_at' => 'immutable_datetime', 'next_audit_at' => 'immutable_datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
