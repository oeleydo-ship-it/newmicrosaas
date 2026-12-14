<?php

namespace App\Domain\Owner\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Owner\Enums\ClaimMethod;
use App\Domain\Owner\Enums\ClaimStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id',
    'user_id',
    'method',
    'status',
    'token',
    'domain',
    'verification_email',
    'failure_reason',
    'last_checked_at',
    'verified_at',
    'expires_at',
])]
class ProductClaim extends Model
{
    protected function casts(): array
    {
        return [
            'method' => ClaimMethod::class,
            'status' => ClaimStatus::class,
            'last_checked_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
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

    public function expectedDnsValue(): string
    {
        return 'aidirectory-verify='.$this->token;
    }

    public function verificationFilePath(): string
    {
        return '/.well-known/aidirectory-'.$this->token.'.txt';
    }
}
