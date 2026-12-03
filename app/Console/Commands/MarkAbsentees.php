<?php

namespace App\Console\Commands;

use App\Enums\LeaveStatus;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\ShiftResolver;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

class MarkAbsentees extends Command
{
    protected $signature = 'attendance:mark-absent {date? : Tanggal (Y-m-d). Bawaan: kemarin}';

    protected $description = 'Catat alpha (atau cuti/izin/sakit yang disetujui) bagi karyawan yang tidak absen pada hari kerja.';

    public function handle(ShiftResolver $shifts): int
    {
        $date = $this->argument('date')
            ? Carbon::parse($this->argument('date'))->startOfDay()
            : today()->subDay();

        if ($date->isFuture()) {
            $this->error('Tanggal tidak boleh di masa depan.');

            return self::FAILURE;
        }

        $nextDay = $date->copy()->addDay()->toDateString();
        $absent = 0;
        $onLeave = 0;

        Employee::query()
            ->activeOn($date)
            ->whereDoesntHave('attendances', fn ($q) => $q
                ->where('attendance_date', '>=', $date->toDateString())
                ->where('attendance_date', '<', $nextDay))
            ->chunkById(200, function ($employees) use ($shifts, $date, $nextDay, &$absent, &$onLeave) {
                foreach ($employees as $employee) {
                    $assignment = $shifts->assignmentFor($employee, $date);

                    if (! $shifts->assignmentWorksOn($assignment, $date)) {
                        continue;
                    }

                    $leave = LeaveRequest::query()
                        ->where('employee_id', $employee->id)
                        ->where('status', LeaveStatus::Approved->value)
                        ->where('start_date', '<', $nextDay)
                        ->where('end_date', '>=', $date->toDateString())
                        ->first();

                    try {
                        Attendance::create([
                            'employee_id' => $employee->id,
                            'shift_id' => $assignment->shift_id,
                            'leave_request_id' => $leave?->id,
                            'attendance_date' => $date->toDateString(),
                            'status' => $leave ? $leave->type->value : 'absent',
                        ]);
                    } catch (UniqueConstraintViolationException) {
                        continue; // sudah terisi oleh proses lain
                    }

                    $leave ? $onLeave++ : $absent++;
                }
            });

        $this->info("{$date->toDateString()}: {$absent} alpha, {$onLeave} cuti/izin/sakit dicatat.");

        return self::SUCCESS;
    }
}
