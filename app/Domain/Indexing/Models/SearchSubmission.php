<?php

namespace App\Domain\Indexing\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One page (or, for Google, the sitemap) that waits to be announced to a search engine, or was. */
class SearchSubmission extends Model
{
    public const INDEXNOW = 'indexnow';

    public const GOOGLE = 'google';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'http_status' => 'integer', 'next_attempt_at' => 'datetime', 'submitted_at' => 'datetime'];
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->where('status', 'pending')->where('next_attempt_at', '<=', now());
    }
}
