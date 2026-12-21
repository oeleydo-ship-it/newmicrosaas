<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** History line shown in the admin; the same event also goes to the application log as structured data. */
class BlogGenerationLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['context' => 'array', 'created_at' => 'datetime'];
    }

    public static function write(string $event, string $message, ?BlogGenerationRun $run = null, ?BlogGenerationSchedule $schedule = null, array $context = [], string $level = 'info'): void
    {
        $scheduleId = $schedule?->id ?? $run?->blog_generation_schedule_id;
        static::query()->create([
            'blog_generation_run_id' => $run?->id, 'blog_generation_schedule_id' => $scheduleId,
            'level' => $level, 'event' => $event, 'message' => Str::limit($message, 1000), 'context' => $context ?: null,
        ]);
        Log::log($level, "blog.{$event}", ['message' => $message, 'run_id' => $run?->id, 'schedule_id' => $scheduleId, 'stage' => $run?->stage] + $context);
    }
}
