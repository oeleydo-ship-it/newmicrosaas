<?php

namespace App\Domain\SocialProof\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['product_id', 'type', 'payload', 'created_at'])]
class SocialProofEvent extends Model
{
    public const UPDATED_AT = null;

    public const UPVOTE = 'upvote';

    public const REVIEW = 'review';

    public const BOOKMARK = 'bookmark';

    protected function casts(): array
    {
        return ['payload' => 'array', 'created_at' => 'immutable_datetime'];
    }
}
