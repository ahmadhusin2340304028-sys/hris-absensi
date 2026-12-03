<?php

namespace App\Http\Requests;

use App\Enums\EmploymentStatus;
use App\Enums\Role;
use App\Models\Employee;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee
            ? $this->user()->can('update', $employee)
            : $this->user()->can('create', Employee::class);
    }

    public function rules(): array
    {
        $employee = $this->route('employee');
        $isUpdate = $employee !== null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee?->user_id)],
            'password' => [$isUpdate ? 'nullable' : 'required', 'string', Password::defaults()],
            'role' => ['required', Rule::in($this->assignableRoles())],
            'is_active' => ['boolean'],

            'employee_number' => ['nullable', 'string', 'max:30', Rule::unique('employees', 'employee_number')->ignore($employee?->id)],
            'id_number' => ['nullable', 'digits:16', Rule::unique('employees', 'id_number')->ignore($employee?->id)],
            'phone' => ['nullable', 'regex:/^[0-9+\-\s()]{8,20}$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],

            'department_id' => ['required', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'position_id' => ['required', Rule::exists('positions', 'id')->whereNull('deleted_at')],
            'supervisor_id' => ['nullable', Rule::exists('employees', 'id')->whereNull('deleted_at'), Rule::notIn($employee ? [$employee->id] : [])],
            'employment_status' => ['required', Rule::enum(EmploymentStatus::class)],
            'join_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:join_date'],
            'leave_quota' => ['required', 'integer', 'min:0', 'max:60'],

            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['boolean'],
            'location_ids' => ['nullable', 'array'],
            'location_ids.*' => [Rule::exists('attendance_locations', 'id')->whereNull('deleted_at')],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'email' => 'email',
            'password' => 'kata sandi',
            'role' => 'role',
            'employee_number' => 'nomor pegawai',
            'id_number' => 'NIK',
            'phone' => 'nomor telepon',
            'address' => 'alamat',
            'birth_date' => 'tanggal lahir',
            'gender' => 'jenis kelamin',
            'department_id' => 'departemen',
            'position_id' => 'jabatan',
            'supervisor_id' => 'atasan',
            'employment_status' => 'status kepegawaian',
            'join_date' => 'tanggal mulai bekerja',
            'end_date' => 'tanggal berakhir',
            'leave_quota' => 'kuota cuti',
            'photo' => 'foto profil',
        ];
    }

    public function messages(): array
    {
        return [
            'id_number.digits' => 'NIK harus terdiri dari 16 digit angka.',
            'phone.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung (8-20 karakter).',
            'photo.max' => 'Ukuran foto profil maksimal 2 MB.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $employee = $this->route('employee');

            if ($employee && $employee->user_id === $this->user()->id) {
                if ($this->input('role') !== $employee->user->role->value) {
                    $validator->errors()->add('role', 'Anda tidak dapat mengubah role akun Anda sendiri.');
                }
                if (! $this->boolean('is_active')) {
                    $validator->errors()->add('is_active', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
                }
            }

            if ($employee && $this->filled('supervisor_id') && $this->createsLoop($employee, (int) $this->input('supervisor_id'))) {
                $validator->errors()->add('supervisor_id', 'Atasan yang dipilih berada di bawah karyawan ini (membentuk lingkaran).');
            }
        });
    }

    /**
     * Admin boleh memberi semua role. HRD hanya Karyawan dan Manager.
     *
     * @return array<int, string>
     */
    private function assignableRoles(): array
    {
        return $this->user()->hasRole(Role::Admin)
            ? array_map(fn (Role $role) => $role->value, Role::cases())
            : [Role::Employee->value, Role::Manager->value];
    }

    private function createsLoop(Employee $employee, int $supervisorId): bool
    {
        $currentId = $supervisorId;

        for ($depth = 0; $depth < 20 && $currentId; $depth++) {
            if ($currentId === $employee->id) {
                return true;
            }
            $currentId = (int) Employee::query()->whereKey($currentId)->value('supervisor_id');
        }

        return false;
    }
}
