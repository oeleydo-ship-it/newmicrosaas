<?php

namespace App\Domain\Monitoring\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['uptime_monitor_id', 'is_up', 'status_code', 'response_ms', 'error', 'checked_at'])]
class UptimeCheck extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'is_up' => 'boolean',
            'checked_at' => 'immutable_datetime',
        ];
    }

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(UptimeMonitor::class, 'uptime_monitor_id');
    }
}
