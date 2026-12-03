<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\AttendanceLocation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Http\UploadedFile;

/**
 * Data uji: satu departemen dengan shift 08:00-17:00 (toleransi 10 menit, lembur setelah 30 menit),
 * jadwal Senin-Jumat, dan satu lokasi kantor beradius 100 m.
 */
trait AttendanceFixtures
{
    protected Department $dept;

    protected Shift $shift;

    protected WorkSchedule $schedule;

    protected AttendanceLocation $office;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUpWorkplace(): void
    {
        $this->dept = Department::create(['name' => 'Umum', 'code' => 'GEN']);
        Position::create(['name' => 'Staf']);
        $this->shift = Shift::create([
            'name' => 'Reguler', 'start_time' => '08:00', 'end_time' => '17:00',
            'late_tolerance_min' => 10, 'overtime_after_min' => 30,
        ]);
        $this->schedule = WorkSchedule::create(['name' => 'Senin-Jumat', 'work_days' => [1, 2, 3, 4, 5]]);
        EmployeeShift::create([
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'work_schedule_id' => $this->schedule->id,
            'effective_from' => '2026-01-01',
        ]);
        $this->office = AttendanceLocation::create([
            'name' => 'Kantor', 'latitude' => -6.1753924, 'longitude' => 106.8271528, 'radius_m' => 100,
        ]);
    }

    protected function makeEmployee(Role $role = Role::Employee, ?Employee $supervisor = null, bool $withLocation = true, ?Department $department = null): Employee
    {
        $user = User::factory()->create(['role' => $role]);
        $employee = Employee::create([
            'user_id' => $user->id,
            'department_id' => ($department ?? $this->dept)->id,
            'position_id' => Position::query()->first()->id,
            'supervisor_id' => $supervisor?->id,
            'employee_number' => 'T-'.$user->id,
            'join_date' => '2026-01-01',
        ]);

        if ($withLocation) {
            $employee->locations()->attach($this->office->id);
        }

        return $employee;
    }

    protected function selfie(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('selfie.png', base64_decode(self::PNG));
    }

    /** @return array{0: float, 1: float} */
    protected function atOffice(): array
    {
        return [-6.1753924, 106.8271528];
    }

    /** @return array{0: float, 1: float} */
    protected function farAway(): array
    {
        return [-6.2000000, 106.8500000];
    }
}
