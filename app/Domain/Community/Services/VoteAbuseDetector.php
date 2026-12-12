<?php

namespace App\Domain\Community\Services;

use App\Domain\Community\Models\AbuseFlag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Flags (never blocks) an account that adds more than community.vote_burst.threshold votes within the window.
 * Per account only; the IP is recorded as context but never counted, so a shared IP alone cannot flag anyone.
 */
class VoteAbuseDetector
{
    public const KIND = 'vote_burst';

    public function handle(User $user, ?string $ip = null): ?AbuseFlag
    {
        $threshold = (int) config('community.vote_burst.threshold');
        $window = (int) config('community.vote_burst.window_seconds');

        $votes = DB::table('product_votes')->where('user_id', $user->getKey())->where('created_at', '>=', now()->subSeconds($window))->count();
        if ($votes <= $threshold) {
            return null;
        }

        $recent = AbuseFlag::query()->where('user_id', $user->getKey())->where('kind', self::KIND)
            ->where('created_at', '>=', now()->subSeconds((int) config('community.vote_burst.flag_cooldown_seconds')))->exists();
        if ($recent) {
            return null;
        }

        return AbuseFlag::create([
            'user_id' => $user->getKey(),
            'kind' => self::KIND,
            'ip' => $ip,
            'details' => ['votes_in_window' => $votes, 'window_seconds' => $window, 'threshold' => $threshold],
        ]);
    }
}
