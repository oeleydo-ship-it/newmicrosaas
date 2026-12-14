<?php

namespace App\Domain\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * `is_public = false` is the "private profile" switch: bio, website and the review list are then visible to the owner
 * and admins only. Name, username, avatar initial and join date are always public. The email is never public.
 */
#[Fillable(['username', 'display_name', 'website', 'bio', 'links', 'is_public', 'show_email', 'show_activity'])]
class Profile extends Model
{
    protected function casts(): array
    {
        return [
            'links' => 'array',
            'is_public' => 'boolean',
            'show_email' => 'boolean',
            'show_activity' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
