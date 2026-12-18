<?php

namespace App\Domain\SocialProof\Models;

use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['product_id', 'user_id', 'public_key', 'enabled', 'settings'])]
class SocialProofWidget extends Model
{
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'settings' => 'array'];
    }

    public static function newKey(): string
    {
        return 'sp_'.Str::lower(Str::random(24));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function channelName(): string
    {
        return 'social-proof.'.$this->public_key;
    }
}
