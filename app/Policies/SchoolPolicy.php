<?php

namespace App\Policies;

use App\Models\School;
use App\Models\User;

class SchoolPolicy
{
    public function update(User $user, School $school): bool
    {
        return $user->isAdmin()
            && $user->canAccessSchool()
            && (int) $user->school_id === (int) $school->id;
    }

    public function manageAcademicCalendar(
        User $user,
        School $school
    ): bool {
        return $this->update($user, $school);
    }

    public function manageMasterData(
        User $user,
        School $school
    ): bool {
        return $this->update($user, $school);
    }
}