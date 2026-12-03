<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class EmployeeService
{
    public const DISK = 'local';

    public const PHOTO_DIR = 'employee-photos';

    public function __construct(private readonly ImageOptimizer $images)
    {
    }

    private const USER_FIELDS = ['name', 'email', 'role', 'is_active'];

    private const EMPLOYEE_FIELDS = [
        'employee_number', 'id_number', 'phone', 'address', 'birth_date', 'gender',
        'department_id', 'position_id', 'supervisor_id', 'employment_status',
        'join_date', 'end_date', 'leave_quota',
    ];

    /**
     * Membuat akun login dan data karyawan dalam satu transaksi.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?UploadedFile $photo = null): Employee
    {
        $path = $photo ? $this->images->store($photo, self::PHOTO_DIR, self::DISK, 512) : null;

        try {
            return DB::transaction(function () use ($data, $path) {
                $user = User::create(Arr::only($data, self::USER_FIELDS) + [
                    'password' => $data['password'],
                    'email_verified_at' => now(),
                ]);

                $attributes = Arr::only($data, self::EMPLOYEE_FIELDS);
                $attributes['employee_number'] = $attributes['employee_number'] ?? $this->nextNumber();

                $employee = Employee::create($attributes + ['user_id' => $user->id, 'photo_path' => $path]);
                $employee->locations()->sync($data['location_ids'] ?? []);

                ActivityLogger::log('employee.created', $employee, ['name' => $user->name]);

                return $employee;
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk(self::DISK)->delete($path);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Employee $employee, array $data, ?UploadedFile $photo = null, bool $removePhoto = false): Employee
    {
        $oldPhoto = $employee->photo_path;
        $newPhoto = $photo ? $this->images->store($photo, self::PHOTO_DIR, self::DISK, 512) : null;

        try {
            DB::transaction(function () use ($employee, $data, $newPhoto, $removePhoto) {
                $userData = Arr::only($data, self::USER_FIELDS);
                if (! empty($data['password'])) {
                    $userData['password'] = $data['password'];
                }
                $employee->user->update($userData);

                $attributes = Arr::only($data, self::EMPLOYEE_FIELDS);
                if ($newPhoto) {
                    $attributes['photo_path'] = $newPhoto;
                } elseif ($removePhoto) {
                    $attributes['photo_path'] = null;
                }
                $employee->update($attributes);

                if (array_key_exists('location_ids', $data)) {
                    $employee->locations()->sync($data['location_ids']);
                }

                ActivityLogger::log('employee.updated', $employee, ['name' => $employee->user->name]);
            });
        } catch (Throwable $e) {
            if ($newPhoto) {
                Storage::disk(self::DISK)->delete($newPhoto);
            }

            throw $e;
        }

        if ($oldPhoto && ($newPhoto || $removePhoto)) {
            Storage::disk(self::DISK)->delete($oldPhoto);
        }

        return $employee->refresh();
    }

    /**
     * Alasan penghapusan ditolak, atau null jika boleh dihapus.
     */
    public function deletionBlocker(Employee $employee): ?string
    {
        $count = $employee->subordinates()->count();

        return $count > 0
            ? "Karyawan ini masih menjadi atasan {$count} karyawan lain. Pindahkan atasannya terlebih dulu."
            : null;
    }

    /**
     * Soft delete karyawan dan akunnya. Riwayat absensi tetap tersimpan.
     */
    public function delete(Employee $employee): void
    {
        DB::transaction(function () use ($employee) {
            $user = $employee->user;

            ActivityLogger::log('employee.deleted', $employee, ['name' => $user?->name]);

            $employee->delete();
            $user?->forceFill(['is_active' => false])->save();
            $user?->delete();
        });
    }

    public function nextNumber(): string
    {
        $last = Employee::withTrashed()
            ->where('employee_number', 'like', 'EMP-%')
            ->pluck('employee_number')
            ->map(fn (string $number) => (int) substr($number, 4))
            ->max() ?? 0;

        return sprintf('EMP-%04d', $last + 1);
    }
}
