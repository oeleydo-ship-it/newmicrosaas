<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProvisionNewUser
{
    /**
     * Give a freshly created user the default role and a profile.
     */
    public function handle(User $user): User
    {
        return DB::transaction(function () use ($user) {
            $user->assignRole(Role::USER);
            $user->profile()->create(['username' => $this->uniqueUsername($user)]);

            return $user;
        });
    }

    /** The user's profile, created with a generated unique username when an older account has none. */
    public function profileFor(User $user): Profile
    {
        $profile = $user->profile ?? $user->profile()->create(['username' => $this->uniqueUsername($user)]);
        $user->setRelation('profile', $profile); // a cached null from an earlier access must not survive

        return $profile;
    }

    private function uniqueUsername(User $user): string
    {
        $base = Str::of($user->name)->slug('_')->limit(24, '')->toString() ?: 'user';

        do {
            $candidate = $base.'_'.Str::lower(Str::random(5));
        } while (Profile::where('username', $candidate)->exists());

        return $candidate;
    }
}
