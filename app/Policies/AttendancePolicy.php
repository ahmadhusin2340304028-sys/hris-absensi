<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\User;

class AttendancePolicy
{
    /**
     * Admin/HRD: semua. Manager: timnya. Karyawan: miliknya sendiri.
     */
    public function view(User $user, Attendance $attendance): bool
    {
        if ($user->hasRole(Role::Admin, Role::Hrd)) {
            return true;
        }

        $employee = $attendance->employee;

        if ($employee === null) {
            return false;
        }

        if ($employee->user_id === $user->id) {
            return true;
        }

        return $user->hasRole(Role::Manager)
            && $user->employee !== null
            && $employee->supervisor_id === $user->employee->id;
    }
}
