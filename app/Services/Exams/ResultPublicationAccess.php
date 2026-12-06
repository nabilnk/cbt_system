<?php

declare(strict_types=1);
namespace App\Services\Exams;

use App\Models\User;
use BackedEnum;

final class ResultPublicationAccess
{
    public function requireRole(User $actor, string $role): int
    {
        $value = $actor->role instanceof BackedEnum ? $actor->role->value : $actor->role;
        abort_unless($actor->is_active && $value === $role && (int) $actor->school_id > 0, 403);
        return (int) $actor->school_id;
    }
}