<?php

namespace App\Domain\Content\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BlogPost extends Model
{
    use SoftDeletes;

    protected $table = 'blog_posts';

    protected $fillable = [
        'title',
        'slug',
        'excerpt',
        'content',
        'cover_image_url',
        'category',
        'tags',
        'status',
        'is_featured',
        'is_ai_generated',
        'reading_time_minutes',
        'views_count',
        'published_at',
        'meta_title',
        'meta_description',
        'focus_keyword',
        'secondary_keywords',
        'canonical_url',
        'og_image_url',
        'noindex',
        'seo_score',
        'faq_schema',
        'author_id',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'secondary_keywords' => 'array',
            'faq_schema' => 'array',
            'is_featured' => 'boolean',
            'is_ai_generated' => 'boolean',
            'noindex' => 'boolean',
            'reading_time_minutes' => 'integer',
            'views_count' => 'integer',
            'seo_score' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', 'published')
            ->where(function (Builder $q) {
                $q->whereNull('published_at')->orWhere('published_at', '<=', now());
            });
    }

    /** Automatically promotes any scheduled posts whose published_at has arrived. */
    public static function publishDueScheduled(): int
    {
        return static::query()
            ->where('status', 'scheduled')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->update([
                'status' => 'published',
                'updated_at' => now(),
            ]);
    }
}
