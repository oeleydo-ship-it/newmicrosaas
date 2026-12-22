<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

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
        'blog_category_id',
        'generation_schedule_id',
        'cover_image_alt',
        'validation',
        'approved_at',
        'approved_by',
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
            'approved_at' => 'datetime',
            'content_updated_at' => 'datetime',
            'validation' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // `category` and `tags` stay the editable text; the taxonomy records and the calendar follow them.
        static::saving(function (self $post) {
            if ($post->isDirty('category') || ($post->blog_category_id === null && filled($post->category))) {
                $category = filled($post->category) ? BlogCategory::named((string) $post->category) : null;
                $post->blog_category_id = $category?->id;
                $post->category = $category?->name;
            }
        });
        static::saved(function (self $post) {
            if ($post->wasRecentlyCreated || $post->wasChanged('tags')) {
                $names = array_filter(array_map(fn ($t) => trim((string) $t), $post->tags ?? []));
                $post->blogTags()->sync(array_unique(array_map(fn (string $t) => BlogTag::named($t)->id, $names)));
            }
            if ($post->generation_schedule_id !== null && ($post->wasChanged('status') || $post->wasChanged('published_at'))) {
                $post->mirrorToCalendar();
            }
        });
        static::deleted(function (self $post) {
            if ($post->generation_schedule_id !== null) {
                BlogGenerationSchedule::query()->whereKey($post->generation_schedule_id)
                    ->update(['status' => BlogScheduleStatus::Cancelled, 'error_message' => 'The article was deleted.', 'updated_at' => now()]);
            }
        });
    }

    private function mirrorToCalendar(): void
    {
        $status = match ($this->status) {
            'published' => BlogScheduleStatus::Published,
            'scheduled' => BlogScheduleStatus::Scheduled,
            'review' => BlogScheduleStatus::AwaitingApproval,
            default => null,
        };
        if ($status !== null) {
            BlogGenerationSchedule::query()->whereKey($this->generation_schedule_id)->update([
                'status' => $status, 'publish_at' => $status === BlogScheduleStatus::AwaitingApproval ? DB::raw('publish_at') : $this->published_at,
                'completed_at' => DB::raw('coalesce(completed_at, now())'), 'updated_at' => now(),
            ]);
        }
    }

    public function blogCategory(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class);
    }

    public function blogTags(): BelongsToMany
    {
        return $this->belongsToMany(BlogTag::class, 'blog_post_tags');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BlogGenerationSchedule::class, 'generation_schedule_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }
}
