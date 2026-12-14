<?php

namespace App\Domain\Community\Services;

use App\Models\User;
use App\Notifications\DirectoryNotification;
use Illuminate\Support\Facades\DB;

/**
 * Sends a notification at most once per (user, notification type, subject).
 *
 * The dedupe key is claimed with INSERT ... ON CONFLICT DO NOTHING on the unique index of notification_dedupes, in the
 * caller's transaction (a rollback releases it), so concurrent or repeated events cannot notify twice. Only the call that
 * inserted the key sends. Channels (in-app always, mail per preference) are chosen by the notification's via().
 */
class Notifier
{
    /** @return bool true when the notification was sent (false: the same subject was already notified) */
    public static function send(User $user, DirectoryNotification $notification, string $subject): bool
    {
        return DB::transaction(function () use ($user, $notification, $subject) {
            $claimed = DB::affectingStatement(
                'insert into notification_dedupes (user_id, type, subject, created_at) values (?, ?, ?, ?) on conflict (user_id, type, subject) do nothing',
                [$user->getKey(), $notification::type(), $subject, now()],
            ) === 1;

            if ($claimed) {
                $user->notify($notification);
            }

            return $claimed;
        });
    }
}
