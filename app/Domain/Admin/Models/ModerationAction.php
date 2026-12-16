<?php

namespace App\Domain\Admin\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['moderator_id', 'target_type', 'target_id', 'action', 'reason', 'meta'])]
class ModerationAction extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public static function record(User $moderator, string $action, Model $target, ?string $reason = null, array $meta = []): self
    {
        return static::create([
            'moderator_id' => $moderator->getKey(),
            'target_type' => $target->getMorphClass(),
            'target_id' => $target->getKey(),
            'action' => $action,
            'reason' => $reason,
            'meta' => $meta !== [] ? $meta : null,
        ]);
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }
}
