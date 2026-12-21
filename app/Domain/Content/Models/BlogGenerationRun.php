<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One attempt at producing something with AI. `state` is the checkpoint a retry continues from. */
class BlogGenerationRun extends Model
{
    public const ACTIVE = ['queued', 'running'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'state' => 'array', 'heartbeat_at' => 'datetime', 'next_attempt_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime',
            'input_tokens' => 'integer', 'output_tokens' => 'integer', 'cost_micros' => 'integer', 'recoveries' => 'integer', 'job_attempts' => 'integer', 'attempt' => 'integer',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BlogGenerationSchedule::class, 'blog_generation_schedule_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(BlogPost::class, 'blog_post_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(BlogGenerationLog::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /** Merge into the checkpoint and save. */
    public function remember(array $state): void
    {
        $this->forceFill(['state' => array_merge($this->state ?? [], $state), 'heartbeat_at' => now()])->save();
    }
}
