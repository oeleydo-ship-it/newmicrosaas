<?php

namespace App\Domain\Community\Models;

use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductComment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'product_id',
        'user_id',
        'parent_id',
        'body',
        'upvotes_count',
        'hidden_at',
    ];

    protected function casts(): array
    {
        return [
            'upvotes_count' => 'integer',
            'hidden_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function upvotes(): HasMany
    {
        return $this->hasMany(ProductCommentUpvote::class, 'comment_id');
    }
}
