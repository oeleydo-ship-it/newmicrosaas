<?php

namespace App\Domain\Submission\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Models\User;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'submitted_url', 'normalized_url', 'canonical_url', 'domain', 'status', 'failure_reason', 'product_id', 'attempts', 'submitted_at', 'reviewed_at', 'reviewed_by', 'rejection_reason'])]
class Submission extends Model
{
    /** @use HasFactory<SubmissionFactory> */
    use HasFactory;

    protected static function newFactory(): SubmissionFactory
    {
        return SubmissionFactory::new();
    }

    protected function casts(): array
    {
        return ['status' => SubmissionStatus::class, 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function extractionJobs(): HasMany
    {
        return $this->hasMany(ExtractionJob::class);
    }

    public function extractionResults(): HasMany
    {
        return $this->hasMany(ExtractionResult::class);
    }
}
