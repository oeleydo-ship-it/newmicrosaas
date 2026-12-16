<?php

namespace App\Domain\Billing\Models;

use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'product_id',
    'stripe_payment_intent_id',
    'stripe_session_id',
    'amount_minor',
    'currency',
    'status',
    'description',
    'paid_at',
])]
class Payment extends Model
{
    protected function casts(): array
    {
        return ['paid_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
