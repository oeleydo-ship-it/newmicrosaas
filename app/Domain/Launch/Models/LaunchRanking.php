<?php

namespace App\Domain\Launch\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['date', 'launch_id', 'rank', 'votes', 'badge'])]
class LaunchRanking extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function launch(): BelongsTo
    {
        return $this->belongsTo(Launch::class);
    }
}
