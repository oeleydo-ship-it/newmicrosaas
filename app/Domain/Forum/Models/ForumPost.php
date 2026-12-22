<?php

namespace App\Domain\Forum\Models;

use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ForumPost extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'topic_id',
        'user_id',
        'product_id',
        'title',
        'slug',
        'body',
        'link_url',
        'image_url',
        'video_url',
        'status_badges',
        'score',
        'comments_count',
        'is_pinned',
        'is_locked',
        'hidden_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'comments_count' => 'integer',
            'is_pinned' => 'boolean',
            'is_locked' => 'boolean',
            'is_automated' => 'boolean',
            'status_badges' => 'array',
            'hidden_at' => 'datetime',
            'content_updated_at' => 'datetime',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(ForumTopic::class, 'topic_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(ForumVote::class, 'post_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ForumComment::class, 'post_id');
    }
}
