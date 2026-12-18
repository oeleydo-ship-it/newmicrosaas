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
    'stripe_subscription_id',
    'stripe_customer_id',
    'plan',
    'status',
    'amount_minor',
    'currency',
    'current_period_end',
    'canceled_at',
    'cancel_at_period_end',
])]
class Subscription extends Model
{
    protected function casts(): array
    {
        return [
            'current_period_end' => 'immutable_datetime',
            'canceled_at' => 'immutable_datetime',
            'cancel_at_period_end' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->canceled_at === null;
    }
}
