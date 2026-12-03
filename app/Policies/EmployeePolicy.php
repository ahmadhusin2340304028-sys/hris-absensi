<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin, Role::Hrd);
    }

    /**
     * Admin/HRD: semua. Manager: timnya. Karyawan: dirinya sendiri.
     */
    public function view(User $user, Employee $employee): bool
    {
        if ($user->hasRole(Role::Admin, Role::Hrd) || $employee->user_id === $user->id) {
            return true;
        }

        return $user->hasRole(Role::Manager)
            && $user->employee !== null
            && $employee->supervisor_id === $user->employee->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Admin, Role::Hrd);
    }

    /**
     * Admin mengelola semua akun. HRD hanya akun Karyawan dan Manager,
     * sehingga akun Admin/HRD (termasuk miliknya) hanya bisa diubah Admin.
     */
    public function update(User $user, Employee $employee): bool
    {
        if ($user->hasRole(Role::Admin)) {
            return true;
        }

        return $user->hasRole(Role::Hrd)
            && ! ($employee->user?->hasRole(Role::Admin, Role::Hrd) ?? false);
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $employee->user_id !== $user->id && $this->update($user, $employee);
    }
}
