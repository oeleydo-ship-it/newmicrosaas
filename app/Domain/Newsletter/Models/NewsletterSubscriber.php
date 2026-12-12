<?php

namespace App\Domain\Newsletter\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['email', 'status', 'topics', 'confirm_token', 'unsubscribe_token', 'confirmation_sent_at', 'confirmed_at', 'unsubscribed_at'])]
class NewsletterSubscriber extends Model
{
    public const TOPICS = ['weekly_trending', 'new_launches', 'popular_tools', 'category'];

    protected $hidden = ['confirm_token', 'unsubscribe_token'];

    protected function casts(): array
    {
        return [
            'topics' => 'array',
            'confirmation_sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
