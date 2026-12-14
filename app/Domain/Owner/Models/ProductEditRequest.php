<?php

namespace App\Domain\Owner\Models;

use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'user_id', 'status', 'proposed_changes', 'reviewed_by', 'reviewed_at', 'review_notes'])]
class ProductEditRequest extends Model
{
    protected function casts(): array
    {
        return [
            'proposed_changes' => 'array',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
