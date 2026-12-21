<?php

namespace App\Domain\Forum\Models;

use App\Domain\Content\Models\BlogAutomationSettings;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The single row of settings for automatic forum threads. The AI provider and budget are those of the blog automation. */
class ForumAutomationSettings extends Model
{
    /** Launch threads come from the directory itself, and in "show and tell" members present their own work. */
    private const NOT_BY_DEFAULT = ['product-launches', 'show-and-tell'];

    protected $guarded = ['id', 'singleton'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'news_enabled' => 'boolean', 'topic_ids' => 'array', 'threads_per_day' => 'integer', 'start_hour' => 'integer', 'end_hour' => 'integer', 'next_post_at' => 'datetime'];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->firstOrCreate(['singleton' => true], ['timezone' => BlogAutomationSettings::current()->timezone])->refresh();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return Collection<int, ForumTopic> categories the threads may go to */
    public function categories(): Collection
    {
        return ForumTopic::query()->orderBy('sort_order')->orderBy('name')
            ->when($this->topic_ids === null, fn ($q) => $q->whereNotIn('slug', self::NOT_BY_DEFAULT), fn ($q) => $q->whereIn('id', $this->topic_ids))->get();
    }
}
