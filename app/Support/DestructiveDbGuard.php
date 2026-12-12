<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Makes migrate:fresh, migrate:refresh, migrate:reset and db:wipe refuse to run (Laravel's built-in prohibition)
 * unless the connected database is a test database (name ends in "_test"), APP_ENV is "testing", or the operator
 * sets ALLOW_DESTRUCTIVE_DB=1 on purpose. Production is always prohibited unless explicitly allowed.
 */
final class DestructiveDbGuard
{
    public static function allowed(string $appEnv, ?string $database, bool $explicitAllow): bool
    {
        if ($explicitAllow) {
            return true;
        }

        return $appEnv === 'testing' || ($database !== null && str_ends_with($database, '_test'));
    }

    public static function apply(): void
    {
        $default = config('database.default');
        $database = config("database.connections.$default.database");

        $allow = filter_var(env('ALLOW_DESTRUCTIVE_DB', false), FILTER_VALIDATE_BOOLEAN);

        DB::prohibitDestructiveCommands(! self::allowed((string) config('app.env'), is_string($database) ? $database : null, $allow));
    }
}
