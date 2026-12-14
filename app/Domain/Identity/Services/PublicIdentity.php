<?php

namespace App\Domain\Identity\Services;

use App\Models\User;

/**
 * The ONE name under which a user appears to other people (reviews, profile page, owner badge): the profile's display
 * name, else the username. The account's real name (users.name) and email are never public. A user without an account
 * (deleted, reviews anonymised) is "Deleted user".
 */
class PublicIdentity
{
    public const DELETED = 'Deleted user';

    public static function name(?User $user): string
    {
        $profile = $user?->profile;

        return $user === null ? self::DELETED : ($profile?->display_name ?: $profile?->username ?: 'Member');
    }

    /** Username to link to, only when the profile page can be opened. */
    public static function username(?User $user): ?string
    {
        return $user?->profile?->username;
    }

    public static function initial(?User $user): string
    {
        return mb_strtoupper(mb_substr(self::name($user), 0, 1)) ?: '?';
    }
}
