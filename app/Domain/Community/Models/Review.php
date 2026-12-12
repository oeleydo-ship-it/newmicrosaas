<?php

namespace App\Domain\Community\Models;

use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['product_id', 'user_id', 'rating', 'title', 'body', 'edited_at'])]
class Review extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'helpful_count' => 'integer',
            'edited_at' => 'datetime',
            'hidden_at' => 'datetime',
            'owner_responded_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ReviewRevision::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class);
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /** Counted in ratings and shown publicly. */
    public function scopeVisible($query)
    {
        return $query->whereNull('reviews.hidden_at');
    }
}
