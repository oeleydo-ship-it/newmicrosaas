<?php

namespace App\Domain\Launch\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'product_id',
    'created_by',
    'slug',
    'status',
    'tagline',
    'description',
    'launch_date',
    'scheduled_at',
    'ends_at',
    'activated_at',
    'ended_at',
    'finalized_at',
    'votes_count',
    'comments_count',
])]
class Launch extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => LaunchStatus::class,
            'launch_date' => 'date:Y-m-d',
            'scheduled_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'finalized_at' => 'immutable_datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(LaunchVote::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(LaunchComment::class);
    }

    public function rankings(): HasMany
    {
        return $this->hasMany(LaunchRanking::class);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->whereIn('status', [
            LaunchStatus::Scheduled->value,
            LaunchStatus::Live->value,
            LaunchStatus::Ended->value,
        ]);
    }
}
