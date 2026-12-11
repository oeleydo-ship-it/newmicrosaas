<?php

namespace App\Domain\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['username', 'bio', 'links', 'is_public', 'show_email', 'show_activity'])]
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
