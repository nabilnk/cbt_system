<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessSchool()
            && $user->isAdmin();
    }

    public function view(
        User $user,
        User $target
    ): bool {
        if (! $user->canAccessSchool()) {
            return false;
        }

        if ($user->school_id !== $target->school_id) {
            return false;
        }

        return $user->isAdmin()
            || $user->is($target);
    }
}