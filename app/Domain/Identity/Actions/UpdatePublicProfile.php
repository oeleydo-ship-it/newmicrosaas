<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Profile;
use App\Models\User;

/** Saves the public profile fields. Validation lives in PublicProfileRequest; the unique index guards usernames. */
class UpdatePublicProfile
{
    /** @param array{username: string, display_name?: ?string, bio?: ?string, website?: ?string, is_public: bool} $data */
    public function handle(User $user, array $data): Profile
    {
        $profile = Profile::firstOrNew(['user_id' => $user->id]);
        $profile->user_id = $user->id;
        $profile->fill([
            'username' => strtolower($data['username']),
            'display_name' => filled($data['display_name'] ?? null) ? trim($data['display_name']) : null,
            'bio' => filled($data['bio'] ?? null) ? trim($data['bio']) : null,
            'website' => filled($data['website'] ?? null) ? trim($data['website']) : null,
            'is_public' => (bool) $data['is_public'],
        ])->save();

        return $profile;
    }
}
