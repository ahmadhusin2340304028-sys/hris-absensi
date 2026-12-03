<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\User;

class EmployeeShiftPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(Role::Admin, Role::Hrd, Role::Manager);
    }

    /**
     * Admin/HRD: semua penugasan. Manager: penugasan per karyawan untuk timnya.
     */
    public function update(User $user, EmployeeShift $assignment): bool
    {
        if ($user->hasRole(Role::Admin, Role::Hrd)) {
            return true;
        }

        return $user->hasRole(Role::Manager)
            && $user->employee !== null
            && $assignment->employee_id !== null
            && Employee::query()
                ->whereKey($assignment->employee_id)
                ->where('supervisor_id', $user->employee->id)
                ->exists();
    }

    public function delete(User $user, EmployeeShift $assignment): bool
    {
        return $this->update($user, $assignment);
    }
}
