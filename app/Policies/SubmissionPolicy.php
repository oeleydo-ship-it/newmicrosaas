<?php

namespace App\Policies;

use App\Domain\Identity\Models\Role;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Only the submitting user and admins may see a submission; everyone else gets a 404 (no id enumeration). */
class SubmissionPolicy
{
    public function view(User $user, Submission $submission): Response|bool
    {
        return $submission->user_id === $user->id || $user->hasAnyRole([Role::ADMIN, Role::SUPER_ADMIN])
            ? true
            : Response::denyAsNotFound();
    }
}
