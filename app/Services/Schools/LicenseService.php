<?php

namespace App\Services\Schools;

use App\Enums\UserRole;
use App\Models\School;
use Carbon\CarbonImmutable;

class LicenseService
{
    public function summary(School $school): array
    {
        $license = $school->license()->first();

        $used = $school->users()
            ->where('role', UserRole::Student->value)
            ->count();

        if (! $license) {
            return [
                'status' => 'unconfigured',
                'label' => 'Belum dikonfigurasi',
                'expires_on' => null,
                'remaining_days' => 0,
                'student_limit' => null,
                'students_used' => $used,
                'available_slots' => 0,
            ];
        }

        $today = now($school->timezone)->toDateString();

        $expiry = $license->expires_on->toDateString();

        $active = $today <= $expiry;

        $remainingDays = $active
            ? (int) CarbonImmutable::parse($today, 'UTC')
                ->diffInDays(
                    CarbonImmutable::parse($expiry, 'UTC'),
                    false
                ) + 1
            : 0;

        return [
            'status' => $active ? 'active' : 'expired',

            'label' => $active
                ? 'Lisensi aktif'
                : 'Lisensi kedaluwarsa',

            'expires_on' => $expiry,

            'remaining_days' => $remainingDays,

            'student_limit' => $license->student_limit,

            'students_used' => $used,

            'available_slots' => max(
                0,
                $license->student_limit - $used
            ),
        ];
    }

    public function allowsNewExam(School $school): bool
    {
        return $school->is_active
            && $this->summary($school)['status'] === 'active';
    }
}