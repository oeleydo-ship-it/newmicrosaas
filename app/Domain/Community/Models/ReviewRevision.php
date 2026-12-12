<?php

namespace App\Domain\Community\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['review_id', 'rating', 'title', 'body'])]
class ReviewRevision extends Model
{
    public const UPDATED_AT = null;
}
