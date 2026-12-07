<?php

declare(strict_types=1);
namespace App\Services\Exams;

use App\Models\User;
use BackedEnum;
use App\Models\School;

final class ResultPublicationAccess
{
    public function requireRole(User $actor, string $role): int
    {
        $value = $actor->role instanceof BackedEnum ? $actor->role->value : $actor->role;
        abort_unless($actor->is_active && $value === $role && (int) $actor->school_id > 0, 403);
        return (int) $actor->school_id;
    }
    public function requireFreshRole(User $actor, int $school, string $role, bool $lock = false): User
    {
        abort_unless($this->requireRole($actor, $role) === $school, 403);
        $query = User::query()->where('school_id', $school)->whereKey($actor->id);
        if ($lock) {
            $query->lockForUpdate();
        }
        $fresh = $query->first();
        abort_unless($fresh instanceof User, 403);
        $this->requireRole($fresh, $role);
        $schoolQuery = School::query()->whereKey($school);
        if ($lock) {
            $schoolQuery->lockForUpdate();
        }
        abort_unless($schoolQuery->first()?->is_active === true, 403);
        return $fresh;
    }
}