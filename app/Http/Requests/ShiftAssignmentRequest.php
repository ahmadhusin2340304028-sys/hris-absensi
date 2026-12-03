<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\EmployeeShift;
use App\Services\DashboardService;
use App\Services\ShiftAssignmentService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShiftAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        return $assignment
            ? $this->user()->can('update', $assignment)
            : $this->user()->can('create', EmployeeShift::class);
    }

    public function rules(): array
    {
        $assignment = $this->route('assignment');
        $currentShiftId = $assignment?->shift_id ?? 0;

        $rules = [
            // Shift nonaktif tidak bisa dipilih baru, kecuali yang sedang dipakai penugasan ini.
            'shift_id' => ['required', Rule::exists('shifts', 'id')->whereNull('deleted_at')
                ->where(fn ($q) => $q->where(fn ($w) => $w->where('is_active', true)->orWhere('id', $currentShiftId)))],
            'work_schedule_id' => ['required', Rule::exists('work_schedules', 'id')->whereNull('deleted_at')],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ];

        if ($assignment === null) {
            $employeeRule = [Rule::exists('employees', 'id')->whereNull('deleted_at')];
            if ($this->user()->hasRole(Role::Manager)) {
                $employeeRule[] = Rule::in($this->teamIds());
            }

            $rules += [
                'target_type' => ['required', Rule::in($this->allowedTargets())],
                'department_id' => ['required_if:target_type,department', 'nullable', Rule::exists('departments', 'id')->whereNull('deleted_at')],
                'employee_ids' => ['required_if:target_type,employee', 'nullable', 'array'],
                'employee_ids.*' => $employeeRule,
            ];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'shift_id' => 'shift',
            'work_schedule_id' => 'jadwal kerja',
            'effective_from' => 'tanggal mulai',
            'effective_to' => 'tanggal berakhir',
            'department_id' => 'departemen',
            'employee_ids' => 'karyawan',
            'target_type' => 'target penugasan',
        ];
    }

    public function messages(): array
    {
        return [
            'employee_ids.required_if' => 'Pilih minimal satu karyawan.',
            'department_id.required_if' => 'Pilih departemen.',
            'employee_ids.*.in' => 'Anda hanya dapat menugaskan karyawan di tim Anda.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $assignment = $this->route('assignment');
            $conflicts = $assignment
                ? app(ShiftAssignmentService::class)->conflicts(
                    $assignment->employee_id ? 'employee' : 'department',
                    $assignment->department_id,
                    $assignment->employee_id ? [$assignment->employee_id] : [],
                    $this->input('effective_from'),
                    $assignment->id,
                )
                : app(ShiftAssignmentService::class)->conflicts(
                    $this->input('target_type'),
                    $this->filled('department_id') ? (int) $this->input('department_id') : null,
                    array_map('intval', (array) $this->input('employee_ids', [])),
                    $this->input('effective_from'),
                );

            if ($conflicts !== []) {
                $validator->errors()->add(
                    'effective_from',
                    'Sudah ada penugasan dengan tanggal mulai yang sama untuk: '.implode(', ', array_slice($conflicts, 0, 5))
                        .(count($conflicts) > 5 ? ', dan lainnya' : '').'. Pilih tanggal mulai lain atau ubah penugasan yang ada.'
                );
            }
        });
    }

    /** @return array<int, string> */
    private function allowedTargets(): array
    {
        return $this->user()->hasRole(Role::Manager) ? ['employee'] : ['department', 'employee'];
    }

    /** @return array<int, int> */
    private function teamIds(): array
    {
        return app(DashboardService::class)->scopedEmployees($this->user())->pluck('employees.id')->all();
    }
}
