<?php

namespace App\Domain\Tools\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['product_id', 'user_id', 'url', 'score', 'error', 'summary', 'checks', 'trigger', 'created_at'])]
class SeoAudit extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['summary' => 'array', 'checks' => 'array', 'created_at' => 'immutable_datetime'];
    }
}
