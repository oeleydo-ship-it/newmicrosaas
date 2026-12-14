<?php

namespace App\Domain\Launch\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['launch_id', 'user_id'])]
class LaunchVote extends Model
{
    public const UPDATED_AT = null;

    public function launch(): BelongsTo
    {
        return $this->belongsTo(Launch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
