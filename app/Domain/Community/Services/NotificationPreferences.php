<?php

namespace App\Domain\Community\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Per-user, per-type "also email me" switches (default on). The in-app notification does not depend on them.
 * Types come from config('community.notifications.types').
 */
class NotificationPreferences
{
    /** @return list<string> */
    public static function types(): array
    {
        return array_keys((array) config('community.notifications.types'));
    }

    public static function mailAllowed(User $user, string $type): bool
    {
        $stored = DB::table('notification_preferences')->where('user_id', $user->getKey())->where('type', $type)->value('email');

        return $stored === null ? true : (bool) $stored;
    }

    /** @return array<string, bool> type => email enabled, for every known type */
    public static function forUser(User $user): array
    {
        $stored = DB::table('notification_preferences')->where('user_id', $user->getKey())->pluck('email', 'type');

        return collect(self::types())->mapWithKeys(fn (string $t) => [$t => $stored->has($t) ? (bool) $stored[$t] : true])->all();
    }

    /** @param array<string, bool> $email type => enabled; unknown types are ignored */
    public static function update(User $user, array $email): void
    {
        $now = now();
        foreach (self::types() as $type) {
            if (! array_key_exists($type, $email)) {
                continue;
            }
            DB::statement(
                'insert into notification_preferences (user_id, type, email, created_at, updated_at) values (?, ?, ?, ?, ?)
                 on conflict (user_id, type) do update set email = excluded.email, updated_at = excluded.updated_at',
                [$user->getKey(), $type, (bool) $email[$type] ? 'true' : 'false', $now, $now],
            );
        }
    }
}
