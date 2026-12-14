<?php

namespace App\Domain\Discovery\Models;

use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['user_id', 'name', 'slug', 'description', 'is_public', 'is_featured'])]
class ProductCollection extends Model
{
    protected $table = 'collections';

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'collection_products', 'collection_id', 'product_id')
            ->withPivot(['position', 'note', 'created_at'])
            ->orderBy('collection_products.position')
            ->orderBy('collection_products.id');
    }
}
