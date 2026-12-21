<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One article in the calendar: when it is generated, when it is published, and how that went. */
class BlogGenerationSchedule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => BlogScheduleStatus::class, 'options' => 'array',
            'generate_at' => 'datetime', 'publish_at' => 'datetime', 'due_seen_at' => 'datetime', 'failed_at' => 'datetime', 'completed_at' => 'datetime',
            'is_customized' => 'boolean', 'is_catch_up' => 'boolean', 'error_retryable' => 'boolean', 'runs_count' => 'integer',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(BlogTopic::class, 'blog_topic_id');
    }

    public function post(): HasOne
    {
        return $this->hasOne(BlogPost::class, 'generation_schedule_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(BlogGenerationRun::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function option(string $key, mixed $default = null): mixed
    {
        $value = $this->options[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }
}
