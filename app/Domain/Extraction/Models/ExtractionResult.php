<?php

namespace App\Domain\Extraction\Models;

use App\Domain\Submission\HostKey;
use App\Domain\Submission\Models\Submission;
use Database\Factories\ExtractionResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['submission_id', 'data', 'confidence', 'assets', 'fetched_final_url'])]
class ExtractionResult extends Model
{
    /** @use HasFactory<ExtractionResultFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (ExtractionResult $r) {
            if (! $r->exists || $r->isDirty('fetched_final_url')) {
                $r->final_host = HostKey::make()->fromUrl($r->fetched_final_url);
            }
        });
    }

    protected static function newFactory(): ExtractionResultFactory
    {
        return ExtractionResultFactory::new();
    }

    protected function casts(): array
    {
        return ['data' => 'array', 'confidence' => 'array', 'assets' => 'array'];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(ExtractionSource::class);
    }
}
