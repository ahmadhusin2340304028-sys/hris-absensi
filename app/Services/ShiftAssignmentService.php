<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeShift;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Penugasan shift. Aturan: untuk satu target (karyawan atau departemen) tidak boleh ada dua
 * penugasan dengan tanggal mulai yang sama. Penugasan dengan tanggal mulai lebih baru
 * menggantikan yang lama mulai tanggal tersebut (ShiftResolver).
 */
class ShiftAssignmentService
{
    /**
     * @param  array<string, mixed>  $data  target_type, department_id, employee_ids, shift_id, work_schedule_id, effective_from, effective_to
     * @return Collection<int, EmployeeShift>
     */
    public function create(array $data): Collection
    {
        return DB::transaction(function () use ($data) {
            $common = [
                'shift_id' => $data['shift_id'],
                'work_schedule_id' => $data['work_schedule_id'],
                'effective_from' => $data['effective_from'],
                'effective_to' => $data['effective_to'] ?? null,
            ];

            if ($data['target_type'] === 'department') {
                $rows = collect([EmployeeShift::create($common + ['department_id' => $data['department_id']])]);
                $label = 'Departemen '.Department::query()->whereKey($data['department_id'])->value('name');
            } else {
                $rows = collect($data['employee_ids'])->unique()
                    ->map(fn ($id) => EmployeeShift::create($common + ['employee_id' => $id]));
                $label = $rows->count().' karyawan';
            }

            ActivityLogger::log('assignment.created', $rows->first(), ['name' => $label]);

            return $rows;
        });
    }

    /**
     * @param  array<string, mixed>  $data  shift_id, work_schedule_id, effective_from, effective_to
     */
    public function update(EmployeeShift $assignment, array $data): EmployeeShift
    {
        $assignment->update([
            'shift_id' => $data['shift_id'],
            'work_schedule_id' => $data['work_schedule_id'],
            'effective_from' => $data['effective_from'],
            'effective_to' => $data['effective_to'] ?? null,
        ]);

        ActivityLogger::log('assignment.updated', $assignment, ['name' => $assignment->load(['employee.user', 'department'])->targetLabel()]);

        return $assignment;
    }

    public function delete(EmployeeShift $assignment): void
    {
        $label = $assignment->load(['employee.user', 'department'])->targetLabel();

        $assignment->delete();
        ActivityLogger::log('assignment.deleted', null, ['name' => $label]);
    }

    /**
     * Nama target yang sudah punya penugasan dengan tanggal mulai yang sama.
     *
     * @param  array<int, int>  $employeeIds
     * @return array<int, string>
     */
    public function conflicts(string $targetType, ?int $departmentId, array $employeeIds, string $effectiveFrom, ?int $ignoreId = null): array
    {
        $next = date('Y-m-d', strtotime($effectiveFrom.' +1 day'));

        $query = EmployeeShift::query()
            ->where('effective_from', '>=', $effectiveFrom)
            ->where('effective_from', '<', $next)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId));

        if ($targetType === 'department') {
            return $query->where('department_id', $departmentId)->exists()
                ? ['Departemen '.Department::query()->whereKey($departmentId)->value('name')]
                : [];
        }

        $taken = (clone $query)->whereIn('employee_id', $employeeIds)->pluck('employee_id');

        return Employee::query()->with('user')->whereIn('id', $taken)->get()
            ->map(fn (Employee $employee) => $employee->user?->name ?? $employee->employee_number)
            ->all();
    }
}
