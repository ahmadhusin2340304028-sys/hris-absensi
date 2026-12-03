<?php

namespace App\Policies;

use App\Enums\LeaveStatus;
use App\Enums\Role;
use App\Models\LeaveRequest;
use App\Models\User;

class LeaveRequestPolicy
{
    /**
     * Pemilik, Admin/HRD, dan Manager untuk anggota timnya.
     */
    public function view(User $user, LeaveRequest $leave): bool
    {
        if ($user->hasRole(Role::Admin, Role::Hrd) || $this->isOwner($user, $leave)) {
            return true;
        }

        return $this->supervises($user, $leave);
    }

    /**
     * Berwenang menyetujui/menolak: Admin/HRD atau atasan langsung, tidak pernah untuk pengajuan sendiri.
     */
    public function decide(User $user, LeaveRequest $leave): bool
    {
        if ($this->isOwner($user, $leave)) {
            return false;
        }

        return $user->hasRole(Role::Admin, Role::Hrd) || $this->supervises($user, $leave);
    }

    /**
     * Pemilik dapat membatalkan yang menunggu. Admin/HRD dapat membatalkan atau mencabut
     * pengajuan orang lain, termasuk yang sudah disetujui.
     */
    public function cancel(User $user, LeaveRequest $leave): bool
    {
        if ($this->isOwner($user, $leave)) {
            return $leave->status === LeaveStatus::Pending;
        }

        return $user->hasRole(Role::Admin, Role::Hrd)
            && in_array($leave->status, [LeaveStatus::Pending, LeaveStatus::Approved], true);
    }

    private function isOwner(User $user, LeaveRequest $leave): bool
    {
        return $leave->employee?->user_id === $user->id;
    }

    private function supervises(User $user, LeaveRequest $leave): bool
    {
        return $user->hasRole(Role::Manager)
            && $user->employee !== null
            && $leave->employee?->supervisor_id === $user->employee->id;
    }
}
