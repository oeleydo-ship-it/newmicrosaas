<?php

namespace App\Notifications;

use App\Domain\Community\Services\NotificationPreferences;
use App\Models\User;
use App\Support\Realtime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Base of every platform notification. Send them through Notifier (dedupe), not $user->notify().
 *
 * Channels: `database` (in-app) always; `mail` only while the user's preference for this type allows it.
 */
abstract class DirectoryNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /** Key in config('community.notifications.types'). */
    abstract public static function type(): string;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        // Live in-app delivery (bell count + toast) over Reverb when it is configured.
        $live = Realtime::enabled() ? ['broadcast'] : [];
        if ($notifiable instanceof User && ! NotificationPreferences::mailAllowed($notifiable, static::type())) {
            return ['database', ...$live];
        }

        return ['mail', 'database', ...$live];
    }

    /** User-supplied names go into markdown mail text: drop markup characters. */
    public static function plain(string $text): string
    {
        return trim((string) preg_replace('/[<>\[\]()`*_#|\\\\]/', '', strip_tags($text)));
    }
}
