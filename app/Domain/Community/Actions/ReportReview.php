<?php

namespace App\Domain\Community\Actions;

use App\Domain\Community\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReportReview
{
    /** One report per user and review; a repeat is a no-op. Returns true when a new report row was created. */
    public function handle(User $user, Review $review, string $reason, ?string $details): bool
    {
        return DB::affectingStatement(
            'insert into review_reports (review_id, user_id, reason, details, created_at, updated_at) values (?, ?, ?, ?, ?, ?) on conflict (review_id, user_id) do nothing',
            [$review->id, $user->id, $reason, filled($details) ? trim($details) : null, now(), now()],
        ) === 1;
    }
}
