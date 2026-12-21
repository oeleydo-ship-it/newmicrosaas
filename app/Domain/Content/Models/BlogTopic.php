<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** An article idea in the backlog. The unique fingerprint keeps the same idea from being stored twice. */
#[Fillable(['title', 'fingerprint', 'primary_keyword', 'secondary_keywords', 'format', 'category', 'angle', 'source', 'status', 'relevance', 'priority', 'search_volume', 'keyword_difficulty', 'created_by', 'sources', 'trend', 'expires_at'])]
class BlogTopic extends Model
{
    public const FORMATS = ['guide', 'roundup', 'comparison', 'spotlight', 'trends'];

    protected function casts(): array
    {
        return ['secondary_keywords' => 'array', 'relevance' => 'integer', 'priority' => 'integer', 'search_volume' => 'integer', 'keyword_difficulty' => 'integer', 'sources' => 'array', 'trend' => 'integer', 'expires_at' => 'datetime'];
    }

    public function schedule(): HasOne
    {
        return $this->hasOne(BlogGenerationSchedule::class);
    }
}
