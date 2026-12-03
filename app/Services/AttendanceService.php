<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Exceptions\AttendanceException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class AttendanceService
{
    public const DISK = 'local';

    public function __construct(
        private readonly ShiftResolver $shifts,
        private readonly GeofenceService $geofence,
        private readonly ImageOptimizer $images,
    ) {
    }

    /**
     * Keadaan absensi karyawan saat ini.
     * state: no_schedule | day_off | leave | too_early | closed | ready_in | ready_out | done | recorded
     *
     * @return array<string, mixed>
     */
    public function context(Employee $employee, ?CarbonInterface $now = null): array
    {
        $now = Carbon::instance($now ?? now());
        [$date, $attendance] = $this->currentRecord($employee, $now);
        $assignment = $this->shifts->assignmentFor($employee, $date);
        $shift = $attendance?->shift ?? $assignment?->shift;

        $context = [
            'now' => $now,
            'date' => $date,
            'attendance' => $attendance,
            'shift' => $shift,
            'window' => $shift ? $this->shifts->window($shift, $date) : null,
            'state' => 'no_schedule',
            'message' => null,
        ];

        if ($attendance) {
            if ($attendance->check_in_at === null) {
                return $this->with($context, 'recorded', "Hari ini tercatat sebagai {$attendance->status->label()}.");
            }

            return $attendance->check_out_at === null
                ? $this->with($context, 'ready_out')
                : $this->with($context, 'done', 'Absensi hari ini sudah lengkap.');
        }

        if (! $assignment || ! $assignment->shift || ! $assignment->workSchedule) {
            return $this->with($context, 'no_schedule', 'Belum ada jadwal kerja untuk Anda. Hubungi HRD.');
        }

        if (! $this->shifts->assignmentWorksOn($assignment, $date)) {
            return $this->with($context, 'day_off', $this->shifts->isHoliday($date)
                ? 'Hari ini hari libur.'
                : 'Hari ini bukan hari kerja Anda.');
        }

        if ($this->hasApprovedLeave($employee, $date)) {
            return $this->with($context, 'leave', 'Anda memiliki pengajuan cuti, izin, atau sakit yang disetujui untuk hari ini.');
        }

        $opensAt = $context['window']['start']->copy()->subMinutes((int) config('attendance.check_in_window_before_min'));

        if ($now->lt($opensAt)) {
            return $this->with($context, 'too_early', 'Absen masuk dibuka pukul '.$opensAt->format('H:i').'.');
        }

        if ($now->gt($context['window']['end'])) {
            return $this->with($context, 'closed', 'Waktu absen untuk shift hari ini sudah berakhir.');
        }

        return $this->with($context, 'ready_in');
    }

    public function checkIn(Employee $employee, float $lat, float $lng, ?float $accuracy, ?UploadedFile $selfie, ?CarbonInterface $now = null): Attendance
    {
        $now = Carbon::instance($now ?? now());
        $context = $this->context($employee, $now);

        if (in_array($context['state'], ['ready_out', 'done'], true)) {
            throw new AttendanceException('Anda sudah tercatat absen untuk hari ini.');
        }

        if ($context['state'] !== 'ready_in') {
            throw new AttendanceException($context['message'] ?? 'Anda belum dapat melakukan absen masuk saat ini.');
        }

        $geo = $this->validateLocation($employee, $lat, $lng, $accuracy);
        $this->assertSelfie($selfie);

        $shift = $context['shift'];
        $lateMinutes = $this->minutesBetween($context['window']['start'], $now);
        $isLate = $lateMinutes > (int) $shift->late_tolerance_min;

        $path = $selfie ? $this->images->store($selfie, 'attendance-selfies/'.$now->format('Y/m'), self::DISK, 720) : null;

        try {
            return DB::transaction(function () use ($employee, $context, $geo, $lat, $lng, $now, $shift, $isLate, $lateMinutes, $path) {
                $exists = Attendance::query()
                    ->where('employee_id', $employee->id)
                    ->where('attendance_date', '>=', $context['date']->toDateString())
                    ->where('attendance_date', '<', $context['date']->copy()->addDay()->toDateString())
                    ->lockForUpdate()
                    ->exists();

                if ($exists) {
                    throw new AttendanceException('Anda sudah tercatat absen untuk hari ini.');
                }

                return Attendance::create([
                    'employee_id' => $employee->id,
                    'shift_id' => $shift->id,
                    'location_id' => $geo['location']->id,
                    'attendance_date' => $context['date']->toDateString(),
                    'status' => $isLate ? 'late' : 'present',
                    'check_in_at' => $now,
                    'check_in_lat' => $lat,
                    'check_in_lng' => $lng,
                    'check_in_distance_m' => $geo['distance'],
                    'check_in_photo' => $path,
                    'late_minutes' => $isLate ? $lateMinutes : 0,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $this->discard($path);

            throw new AttendanceException('Anda sudah tercatat absen untuk hari ini.');
        } catch (Throwable $e) {
            $this->discard($path);

            throw $e;
        }
    }

    public function checkOut(Employee $employee, float $lat, float $lng, ?float $accuracy, ?UploadedFile $selfie, ?CarbonInterface $now = null): Attendance
    {
        $now = Carbon::instance($now ?? now());
        $context = $this->context($employee, $now);

        if ($context['state'] === 'done') {
            throw new AttendanceException('Anda sudah check-out hari ini.');
        }
        if ($context['state'] !== 'ready_out') {
            throw new AttendanceException('Anda belum check-in, jadi belum bisa check-out.');
        }

        $geo = $this->validateLocation($employee, $lat, $lng, $accuracy);
        $this->assertSelfie($selfie);

        $path = $selfie ? $this->images->store($selfie, 'attendance-selfies/'.$now->format('Y/m'), self::DISK, 720) : null;

        try {
            return DB::transaction(function () use ($context, $geo, $lat, $lng, $now, $path) {
                /** @var Attendance $attendance */
                $attendance = Attendance::query()->with('shift')->lockForUpdate()->findOrFail($context['attendance']->id);

                if ($attendance->check_out_at !== null) {
                    throw new AttendanceException('Anda sudah check-out hari ini.');
                }

                $shift = $attendance->shift
                    ?? throw new AttendanceException('Data shift untuk absensi ini tidak ditemukan. Hubungi HRD.');
                $end = $this->shifts->window($shift, $attendance->attendance_date)['end'];
                $after = $this->minutesBetween($end, $now);
                $threshold = max(1, (int) $shift->overtime_after_min);

                $attendance->update([
                    'check_out_at' => $now,
                    'check_out_lat' => $lat,
                    'check_out_lng' => $lng,
                    'check_out_distance_m' => $geo['distance'],
                    'check_out_photo' => $path,
                    'work_minutes' => max(0, $this->minutesBetween($attendance->check_in_at, $now)),
                    'early_leave_minutes' => max(0, -$after),
                    'overtime_minutes' => $after >= $threshold ? $after : 0,
                ]);

                return $attendance;
            });
        } catch (Throwable $e) {
            $this->discard($path);

            throw $e;
        }
    }

    /**
     * @return array{location: \App\Models\AttendanceLocation, distance: int, within: bool}
     */
    private function validateLocation(Employee $employee, float $lat, float $lng, ?float $accuracy): array
    {
        $max = (int) config('attendance.max_accuracy_m');

        if ($accuracy !== null && $accuracy > $max) {
            throw new AttendanceException(sprintf(
                'Akurasi GPS terlalu rendah (±%d m, maksimal %d m). Pindah ke area terbuka lalu coba lagi.',
                round($accuracy),
                $max,
            ));
        }

        $geo = $this->geofence->check($employee, $lat, $lng);

        if ($geo === null) {
            throw new AttendanceException('Anda belum ditugaskan ke lokasi absensi mana pun. Hubungi HRD.');
        }

        if (! $geo['within']) {
            throw new AttendanceException(sprintf(
                'Anda berada %d m dari %s. Batas radius absensi %d m.',
                $geo['distance'],
                $geo['location']->name,
                $geo['location']->radius_m,
            ));
        }

        return $geo;
    }

    private function assertSelfie(?UploadedFile $selfie): void
    {
        if ($selfie === null && config('attendance.selfie_required')) {
            throw new AttendanceException('Foto selfie wajib diambil.');
        }
    }

    private function discard(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * Catatan yang sedang berjalan: shift lintas hari kemarin yang belum check-out,
     * jika tidak ada maka catatan hari ini.
     *
     * @return array{0: Carbon, 1: Attendance|null}
     */
    private function currentRecord(Employee $employee, Carbon $now): array
    {
        $yesterday = $now->copy()->subDay()->startOfDay();
        $open = $this->recordOn($employee, $yesterday, openOnly: true);

        if ($open?->shift?->is_overnight) {
            $end = $this->shifts->window($open->shift, $yesterday)['end'];

            if ($now->lte($end->copy()->addMinutes((int) config('attendance.check_out_grace_min')))) {
                return [$yesterday, $open];
            }
        }

        $today = $now->copy()->startOfDay();

        return [$today, $this->recordOn($employee, $today)];
    }

    private function recordOn(Employee $employee, Carbon $day, bool $openOnly = false): ?Attendance
    {
        return Attendance::query()
            ->with('shift')
            ->where('employee_id', $employee->id)
            ->where('attendance_date', '>=', $day->toDateString())
            ->where('attendance_date', '<', $day->copy()->addDay()->toDateString())
            ->when($openOnly, fn ($q) => $q->whereNotNull('check_in_at')->whereNull('check_out_at'))
            ->first();
    }

    private function hasApprovedLeave(Employee $employee, Carbon $date): bool
    {
        return LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', LeaveStatus::Approved->value)
            ->where('start_date', '<', $date->copy()->addDay()->toDateString())
            ->where('end_date', '>=', $date->toDateString())
            ->exists();
    }

    /** Selisih menit (dibulatkan ke bawah) dari $from ke $to; negatif jika $to lebih awal. */
    private function minutesBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) floor($from->diffInSeconds($to, false) / 60);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function with(array $context, string $state, ?string $message = null): array
    {
        return ['state' => $state, 'message' => $message] + $context;
    }
}
