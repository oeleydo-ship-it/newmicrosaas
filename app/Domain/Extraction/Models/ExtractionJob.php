<?php

namespace App\Domain\Extraction\Models;

use App\Domain\Submission\Models\Submission;
use Database\Factories\ExtractionJobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['submission_id', 'stage', 'failed_stage', 'status', 'attempts', 'started_at', 'finished_at', 'error_code', 'error_message', 'screenshot_error', 'duration_ms', 'ai_tokens_in', 'ai_tokens_out', 'ai_cost_micros'])]
class ExtractionJob extends Model
{
    /** @use HasFactory<ExtractionJobFactory> */
    use HasFactory;

    protected static function newFactory(): ExtractionJobFactory
    {
        return ExtractionJobFactory::new();
    }

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }
}
