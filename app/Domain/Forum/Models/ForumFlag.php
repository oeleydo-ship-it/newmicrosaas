<?php

namespace App\Domain\Forum\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ForumFlag extends Model
{
    public const REASONS = [
        'spam' => 'Spam or scam',
        'self_promotion' => 'Excessive self-promotion',
        'harassment' => 'Harassment or abuse',
        'off_topic' => 'Off-topic',
        'other' => 'Other',
    ];

    protected $fillable = [
        'flaggable_type',
        'flaggable_id',
        'user_id',
        'reason',
        'details',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'flaggable_id' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
