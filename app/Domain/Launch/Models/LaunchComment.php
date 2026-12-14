<?php

namespace App\Domain\Launch\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['launch_id', 'user_id', 'parent_id', 'body', 'likes_count', 'hidden_at', 'hidden_by', 'hidden_reason'])]
class LaunchComment extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['hidden_at' => 'immutable_datetime'];
    }

    public function launch(): BelongsTo
    {
        return $this->belongsTo(Launch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
