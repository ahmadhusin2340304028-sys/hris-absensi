<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AttendanceLocation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\Holiday;
use App\Notifications\GeneralNotice;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data dummy untuk development. Jangan dipakai di produksi.
 * Semua akun kata sandi: password
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $hr = Department::create(['name' => 'Human Resources', 'code' => 'HR']);
            $it = Department::create(['name' => 'Teknologi Informasi', 'code' => 'IT']);
            Department::create(['name' => 'Operasional', 'code' => 'OPS']);

            $director = Position::create(['name' => 'Administrator Sistem']);
            $hrManager = Position::create(['name' => 'HR Manager']);
            $itManager = Position::create(['name' => 'IT Manager']);
            $staff = Position::create(['name' => 'Staf']);

            $admin = $this->makeEmployee('Admin Sistem', 'admin@hris.test', Role::Admin, 'EMP-0001', $it, $director);
            $hrd = $this->makeEmployee('Dewi HRD', 'hrd@hris.test', Role::Hrd, 'EMP-0002', $hr, $hrManager);
            $manager = $this->makeEmployee('Budi Manager', 'manager@hris.test', Role::Manager, 'EMP-0003', $it, $itManager);
            $this->makeEmployee('Sari Karyawan', 'karyawan@hris.test', Role::Employee, 'EMP-0004', $it, $staff, $manager);

            $shift = Shift::create([
                'name' => 'Shift Reguler',
                'start_time' => '08:00',
                'end_time' => '17:00',
                'late_tolerance_min' => 10,
                'overtime_after_min' => 30,
            ]);
            $schedule = WorkSchedule::create(['name' => 'Senin-Jumat', 'work_days' => [1, 2, 3, 4, 5]]);

            foreach (Department::all() as $department) {
                EmployeeShift::create([
                    'department_id' => $department->id,
                    'shift_id' => $shift->id,
                    'work_schedule_id' => $schedule->id,
                    'effective_from' => now()->startOfYear()->toDateString(),
                ]);
            }

            $office = AttendanceLocation::create([
                'name' => 'Kantor Pusat',
                'address' => 'Ganti dengan alamat kantor Anda',
                'latitude' => -6.1753924,
                'longitude' => 106.8271528,
                'radius_m' => 100,
            ]);
            Employee::query()->each(fn (Employee $e) => $e->locations()->attach($office->id));

            foreach ([
                ['2026-08-17', 'Hari Kemerdekaan RI'],
                ['2026-12-25', 'Hari Raya Natal'],
                ['2027-01-01', 'Tahun Baru 2027'],
            ] as [$date, $name]) {
                Holiday::create(['holiday_date' => $date, 'name' => $name]);
            }
        });

        User::all()->each(fn (User $user) => $user->notify(new GeneralNotice(
            'Selamat datang di '.config('app.name'),
            'Akun Anda sudah aktif. Mulai dari halaman dashboard.',
            route('dashboard', absolute: false),
        )));
    }

    private function makeEmployee(
        string $name,
        string $email,
        Role $role,
        string $number,
        Department $department,
        Position $position,
        ?Employee $supervisor = null,
    ): Employee {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'email_verified_at' => now(),
        ]);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
            'supervisor_id' => $supervisor?->id,
            'employee_number' => $number,
            'employment_status' => 'permanent',
            'join_date' => now()->subYear()->toDateString(),
        ]);
    }
}
