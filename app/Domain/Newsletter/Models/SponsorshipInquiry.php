<?php

namespace App\Domain\Newsletter\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A brand's request to sponsor the newsletter. Stored for admins to review; nothing is sent automatically. */
#[Fillable(['name', 'email', 'company', 'website', 'message', 'timing', 'user_id', 'ip_hash'])]
class SponsorshipInquiry extends Model
{
    public const STATUSES = ['new', 'reviewing', 'contacted', 'closed', 'spam'];

    protected $hidden = ['ip_hash'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public static function hashIp(?string $ip): ?string
    {
        return $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
    }
}
