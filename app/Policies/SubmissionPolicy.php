<?php

namespace App\Policies;

use App\Domain\Identity\Models\Role;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Submitters see and act on their own submissions only; everyone else gets a 404 (no id enumeration).
 * Admins may VIEW (status/progress); moderators and admins may REVIEW (see the full preview and assets in the queue).
 * Acting on a submission (edit, retry, cancel, submit) is owner-only for everybody, super admins included: the
 * controllers use ownedBy() directly because Gate::before would otherwise let a super admin through every ability.
 */
class SubmissionPolicy
{
    public static function ownedBy(User $user, Submission $submission): bool
    {
        return $submission->user_id === $user->id;
    }

    public function view(User $user, Submission $submission): Response|bool
    {
        return self::ownedBy($user, $submission) || $user->hasAnyRole([Role::ADMIN, Role::SUPER_ADMIN])
            ? true
            : Response::denyAsNotFound();
    }

    /** Edit the draft, upload assets, retry, cancel, submit for review. */
    public function act(User $user, Submission $submission): Response|bool
    {
        return self::ownedBy($user, $submission) ? true : Response::denyAsNotFound();
    }

    /** Moderation queue and private asset streaming for reviewers. */
    public function review(User $user, Submission $submission): Response|bool
    {
        return $user->hasAnyRole([Role::MODERATOR, Role::ADMIN, Role::SUPER_ADMIN]) ? true : Response::denyAsNotFound();
    }
}
