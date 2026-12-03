<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\AttendanceLocation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Services\WorkCalendar;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data demo khusus development: 24 karyawan tambahan, absensi 90 hari terakhir,
 * dan beberapa pengajuan menunggu persetujuan. Aman dijalankan berulang.
 *
 * Jalankan setelah db:seed:  php artisan db:seed --class=DemoAttendanceSeeder
 */
class DemoAttendanceSeeder extends Seeder
{
    private const NAMES = [
        'Agus Prasetyo', 'Rina Wulandari', 'Dimas Saputra', 'Putri Maharani', 'Hendra Gunawan', 'Siti Nurhaliza',
        'Fajar Ramadhan', 'Ayu Lestari', 'Rizky Pratama', 'Nadia Safitri', 'Bagas Kurniawan', 'Maya Anggraini',
        'Eko Susilo', 'Dewi Kartika', 'Yoga Permana', 'Intan Permatasari', 'Andi Wijaya', 'Lina Marlina',
        'Taufik Hidayat', 'Wulan Sari', 'Rudi Hartono', 'Citra Dewanti', 'Bayu Nugroho', 'Fitri Handayani',
    ];

    public function run(): void
    {
        if (Department::query()->doesntExist()) {
            $this->command?->error('Jalankan "php artisan db:seed" terlebih dulu.');

            return;
        }

        mt_srand(20261123);

        DB::transaction(function () {
            $this->seedEmployees();
            $this->seedAttendances();
            $this->seedLeaveRequests();
        });

        $this->command?->info('Data demo absensi selesai dibuat (khusus development).');
    }

    private function seedEmployees(): void
    {
        $departments = Department::query()->orderBy('id')->get();
        $staff = Position::firstOrCreate(['name' => 'Staf']);
        $manager = Employee::query()->whereHas('user', fn ($q) => $q->where('email', 'manager@hris.test'))->first();
        $office = AttendanceLocation::query()->first();

        foreach (self::NAMES as $i => $name) {
            $department = $departments[$i % $departments->count()];

            $user = User::firstOrCreate(
                ['email' => sprintf('demo%02d@hris.test', $i + 1)],
                ['name' => $name, 'password' => 'password', 'role' => Role::Employee, 'email_verified_at' => now()],
            );

            $employee = Employee::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'department_id' => $department->id,
                    'position_id' => $staff->id,
                    'supervisor_id' => ($manager && $department->code === 'IT') ? $manager->id : null,
                    'employee_number' => sprintf('EMP-%04d', 100 + $i),
                    'employment_status' => 'permanent',
                    'join_date' => now()->subYears(2)->toDateString(),
                ],
            );

            if ($office) {
                $employee->locations()->syncWithoutDetaching([$office->id]);
            }
        }
    }

    private function seedAttendances(): void
    {
        $calendar = new WorkCalendar();
        $employees = Employee::query()->get();
        $shift = Shift::query()->first();
        $office = AttendanceLocation::query()->first();
        $today = today();
        $rows = [];

        for ($back = 89; $back >= 0; $back--) {
            $date = $today->copy()->subDays($back);

            if (! $calendar->isWorkingDay($date)) {
                continue;
            }

            foreach ($employees as $employee) {
                if ($employee->join_date?->gt($date)) {
                    continue;
                }
                // Hari ini sebagian karyawan memang belum absen.
                if ($back === 0 && mt_rand(1, 100) > 70) {
                    continue;
                }

                $rows[] = $this->makeRow($employee, $date, $shift, $office, $back === 0);
            }
        }

        $columns = array_keys($rows[0] ?? []);
        $update = array_values(array_diff($columns, ['employee_id', 'attendance_date', 'created_at']));

        foreach (array_chunk($rows, 500) as $chunk) {
            Attendance::upsert($chunk, ['employee_id', 'attendance_date'], $update);
        }
    }

    /** @return array<string, mixed> */
    private function makeRow(Employee $employee, CarbonInterface $date, ?Shift $shift, ?AttendanceLocation $office, bool $isToday): array
    {
        $roll = mt_rand(1, 100);
        $status = match (true) {
            $roll <= 80 => 'present',
            $roll <= 90 => 'late',
            $roll <= 93 => 'permission',
            $roll <= 96 => 'sick',
            $roll <= 98 => 'leave',
            default => 'absent',
        };

        if ($isToday && $status === 'absent') {
            $status = 'present';
        }

        $row = [
            'employee_id' => $employee->id,
            'shift_id' => $shift?->id,
            'location_id' => null,
            'leave_request_id' => null,
            'attendance_date' => $date->toDateString(),
            'status' => $status,
            'check_in_at' => null,
            'check_in_lat' => null,
            'check_in_lng' => null,
            'check_in_distance_m' => null,
            'check_in_photo' => null,
            'check_out_at' => null,
            'check_out_lat' => null,
            'check_out_lng' => null,
            'check_out_distance_m' => null,
            'check_out_photo' => null,
            'late_minutes' => 0,
            'early_leave_minutes' => 0,
            'work_minutes' => 0,
            'overtime_minutes' => 0,
            'notes' => null,
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ];

        if (! in_array($status, ['present', 'late'], true)) {
            return $row;
        }

        $inMinutes = $status === 'present' ? mt_rand(7 * 60 + 40, 8 * 60 + 10) : mt_rand(8 * 60 + 11, 9 * 60);
        $checkIn = $date->copy()->startOfDay()->addMinutes($inMinutes);

        $row['location_id'] = $office?->id;
        $row['check_in_at'] = $checkIn->toDateTimeString();
        $row['late_minutes'] = $status === 'late' ? $inMinutes - 8 * 60 : 0;

        if ($office) {
            $row['check_in_lat'] = round($office->latitude + mt_rand(-40, 40) / 100000, 7);
            $row['check_in_lng'] = round($office->longitude + mt_rand(-40, 40) / 100000, 7);
            $row['check_in_distance_m'] = mt_rand(5, 60);
        }

        $leftAlready = ! $isToday || now()->gte($date->copy()->setTime(17, 30));
        if ($leftAlready) {
            $outMinutes = mt_rand(17 * 60, 18 * 60 + 30);
            $checkOut = $date->copy()->startOfDay()->addMinutes($outMinutes);

            $row['check_out_at'] = $checkOut->toDateTimeString();
            $row['work_minutes'] = $outMinutes - $inMinutes;
            $row['overtime_minutes'] = ($outMinutes - 17 * 60) >= 30 ? $outMinutes - 17 * 60 : 0;

            if ($office) {
                $row['check_out_lat'] = $row['check_in_lat'];
                $row['check_out_lng'] = $row['check_in_lng'];
                $row['check_out_distance_m'] = mt_rand(5, 60);
            }
        }

        return $row;
    }

    private function seedLeaveRequests(): void
    {
        if (LeaveRequest::query()->where('reason', 'like', '%(data demo)')->exists()) {
            return;
        }

        Employee::query()->inRandomOrder()->limit(5)->get()->each(function (Employee $employee, int $i) {
            $days = mt_rand(1, 3);
            $start = today()->addDays(7 + $i * 3);

            LeaveRequest::create([
                'employee_id' => $employee->id,
                'type' => $i % 2 === 0 ? 'leave' : 'permission',
                'start_date' => $start->toDateString(),
                'end_date' => $start->copy()->addDays($days - 1)->toDateString(),
                'total_days' => $days,
                'reason' => 'Keperluan keluarga (data demo)',
                'status' => 'pending',
            ]);
        });
    }
}
