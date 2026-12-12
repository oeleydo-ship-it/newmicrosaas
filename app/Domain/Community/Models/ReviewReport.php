<?php

namespace App\Domain\Community\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['review_id', 'user_id', 'reason', 'details', 'resolved_at'])]
class ReviewReport extends Model
{
    public const REASONS = ['spam', 'abusive', 'fake', 'off_topic', 'other'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
