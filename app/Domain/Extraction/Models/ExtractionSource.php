<?php

namespace App\Domain\Extraction\Models;

use Database\Factories\ExtractionSourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['extraction_result_id', 'field', 'source', 'confidence', 'value_excerpt'])]
class ExtractionSource extends Model
{
    /** @use HasFactory<ExtractionSourceFactory> */
    use HasFactory;

    protected static function newFactory(): ExtractionSourceFactory
    {
        return ExtractionSourceFactory::new();
    }

    protected function casts(): array
    {
        return ['confidence' => 'decimal:2'];
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(ExtractionResult::class, 'extraction_result_id');
    }
}
