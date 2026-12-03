<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\Role;
use App\Exceptions\LeaveException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\GeneralNotice;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Throwable;

class LeaveService
{
    public const DISK = 'local';

    public function __construct(private readonly ShiftResolver $shifts)
    {
    }

    /**
     * Kuota cuti tahunan. Pengajuan yang masih menunggu dihitung sebagai terpakai sementara.
     *
     * @return array{quota: int, used: int, pending: int, remaining: int}
     */
    public function usage(Employee $employee, int $year): array
    {
        $base = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', LeaveType::Leave->value)
            ->where('start_date', '>=', "{$year}-01-01")
            ->where('start_date', '<', ($year + 1).'-01-01');

        $used = (int) (clone $base)->where('status', LeaveStatus::Approved->value)->sum('total_days');
        $pending = (int) (clone $base)->where('status', LeaveStatus::Pending->value)->sum('total_days');
        $quota = (int) $employee->leave_quota;

        return ['quota' => $quota, 'used' => $used, 'pending' => $pending, 'remaining' => max(0, $quota - $used - $pending)];
    }

    /** Jumlah hari kerja karyawan dalam rentang (akhir pekan, libur, dan tanpa jadwal tidak dihitung). */
    public function workingDays(Employee $employee, CarbonInterface $from, CarbonInterface $to): int
    {
        return count($this->shifts->workingDates($employee, $from, $to));
    }

    /**
     * Pelanggaran aturan bisnis pengajuan, sebagai [nama kolom => pesan]. Kosong jika valid.
     *
     * @return array<string, string>
     */
    public function problems(Employee $employee, LeaveType $type, CarbonInterface $from, CarbonInterface $to, bool $hasAttachment): array
    {
        $today = today();
        $errors = [];

        if ($type === LeaveType::Leave) {
            if ($from->lt($today)) {
                $errors['start_date'] = 'Cuti hanya dapat diajukan untuk hari ini atau tanggal berikutnya.';
            }
        } else {
            $backdate = (int) config('leave.max_backdate_days');
            if ($from->lt($today->copy()->subDays($backdate))) {
                $errors['start_date'] = "Izin atau sakit paling lama diajukan {$backdate} hari ke belakang.";
            }
        }

        $max = (int) config('leave.max_range_days');
        if ((int) $from->diffInDays($to) + 1 > $max) {
            $errors['end_date'] = "Satu pengajuan paling lama {$max} hari. Pecah menjadi beberapa pengajuan.";
        } elseif ($from->year !== $to->year) {
            $errors['end_date'] = 'Rentang tanggal tidak boleh melewati pergantian tahun. Ajukan terpisah per tahun.';
        }

        if ($errors !== []) {
            return $errors;
        }

        $dates = $this->shifts->workingDates($employee, $from, $to);
        $days = count($dates);

        if ($days === 0) {
            return ['start_date' => 'Rentang tanggal ini tidak mencakup hari kerja Anda (akhir pekan, hari libur, atau tanpa jadwal).'];
        }

        $overlap = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [LeaveStatus::Pending->value, LeaveStatus::Approved->value])
            ->where('start_date', '<', $to->copy()->addDay()->toDateString())
            ->where('end_date', '>=', $from->toDateString())
            ->first();

        if ($overlap) {
            return ['start_date' => sprintf(
                'Bertabrakan dengan pengajuan %s tanggal %s - %s (%s).',
                mb_strtolower($overlap->type->label()),
                $overlap->start_date->translatedFormat('d M Y'),
                $overlap->end_date->translatedFormat('d M Y'),
                mb_strtolower($overlap->status->label()),
            )];
        }

        $attended = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::Late->value])
            ->where('attendance_date', '>=', $from->toDateString())
            ->where('attendance_date', '<', $to->copy()->addDay()->toDateString())
            ->orderBy('attendance_date')
            ->first();

        if ($attended) {
            return ['start_date' => 'Anda sudah tercatat hadir pada '.$attended->attendance_date->translatedFormat('d M Y').'. Ubah rentang tanggalnya.'];
        }

        if ($type === LeaveType::Leave) {
            $remaining = $this->usage($employee, (int) $from->year)['remaining'];
            if ($days > $remaining) {
                return ['end_date' => "Sisa cuti Anda {$remaining} hari (sudah termasuk pengajuan yang menunggu), sedangkan pengajuan ini {$days} hari kerja."];
            }
        }

        $minSick = (int) config('leave.sick_attachment_min_days');
        if ($type === LeaveType::Sick && $days >= $minSick && ! $hasAttachment) {
            return ['attachment' => "Surat keterangan dokter wajib dilampirkan untuk sakit {$minSick} hari kerja atau lebih."];
        }

        return [];
    }

    public function submit(Employee $employee, LeaveType $type, CarbonInterface $from, CarbonInterface $to, string $reason, ?UploadedFile $attachment = null): LeaveRequest
    {
        $days = $this->workingDays($employee, $from, $to);
        $path = $attachment?->store('leave-attachments/'.now()->format('Y/m'), self::DISK);

        try {
            $leave = LeaveRequest::create([
                'employee_id' => $employee->id,
                'type' => $type->value,
                'start_date' => $from->toDateString(),
                'end_date' => $to->toDateString(),
                'total_days' => $days,
                'reason' => $reason,
                'attachment_path' => $path,
                'status' => LeaveStatus::Pending->value,
            ]);
        } catch (Throwable $e) {
            $this->discard($path);

            throw $e;
        }

        ActivityLogger::log('leave.submitted', $leave, ['name' => $employee->user->name]);
        $this->notifyApprovers($leave->load('employee.user'));

        return $leave;
    }

    public function approve(LeaveRequest $leave, User $approver, ?string $note = null): LeaveRequest
    {
        $leave = DB::transaction(function () use ($leave, $approver, $note) {
            $locked = $this->lockPending($leave);
            $locked->update([
                'status' => LeaveStatus::Approved->value,
                'approved_by' => $approver->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);
            $this->applyToAttendance($locked);

            return $locked;
        });

        $this->afterDecision($leave, $approver, 'disetujui', 'leave.approved');

        return $leave;
    }

    public function reject(LeaveRequest $leave, User $approver, string $note): LeaveRequest
    {
        $leave = DB::transaction(function () use ($leave, $approver, $note) {
            $locked = $this->lockPending($leave);
            $locked->update([
                'status' => LeaveStatus::Rejected->value,
                'approved_by' => $approver->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            return $locked;
        });

        $this->afterDecision($leave, $approver, 'ditolak', 'leave.rejected');

        return $leave;
    }

    /**
     * Pemohon membatalkan pengajuan yang menunggu; Admin/HRD juga dapat mencabut pengajuan yang sudah disetujui.
     */
    public function cancel(LeaveRequest $leave, User $actor): LeaveRequest
    {
        $leave = DB::transaction(function () use ($leave, $actor) {
            $locked = LeaveRequest::query()->lockForUpdate()->findOrFail($leave->id);

            if (! in_array($locked->status, [LeaveStatus::Pending, LeaveStatus::Approved], true)) {
                throw new LeaveException('Pengajuan ini tidak dapat dibatalkan.');
            }

            if ($locked->status === LeaveStatus::Approved) {
                $this->revokeFromAttendance($locked);
            }

            $locked->update([
                'status' => LeaveStatus::Cancelled->value,
                'decision_note' => $locked->employee?->user_id === $actor->id ? $locked->decision_note : "Dibatalkan oleh {$actor->name}.",
            ]);

            return $locked;
        });

        ActivityLogger::log('leave.cancelled', $leave, ['name' => $leave->employee->user->name]);

        if ($leave->employee->user_id !== $actor->id) {
            $leave->employee->user?->notify(new GeneralNotice(
                'Pengajuan dibatalkan',
                "Pengajuan {$leave->type->label()} {$leave->start_date->translatedFormat('d M Y')} dibatalkan oleh {$actor->name}.",
                route('leaves.show', $leave, absolute: false),
            ));
        }

        return $leave;
    }

    private function lockPending(LeaveRequest $leave): LeaveRequest
    {
        $locked = LeaveRequest::query()->with('employee')->lockForUpdate()->findOrFail($leave->id);

        if ($locked->status !== LeaveStatus::Pending) {
            throw new LeaveException('Pengajuan ini sudah diproses.');
        }

        return $locked;
    }

    /**
     * Untuk tanggal yang sudah lewat atau hari ini, catat kehadiran sesuai jenis pengajuan.
     * Tanggal mendatang dicatat oleh perintah attendance:mark-absent, dan absen dicegah lewat pengecekan cuti.
     */
    private function applyToAttendance(LeaveRequest $leave): void
    {
        $employee = $leave->employee;
        $today = today();

        foreach ($this->shifts->workingDates($employee, $leave->start_date, $leave->end_date) as $date) {
            $day = Carbon::parse($date);

            if ($day->gt($today)) {
                continue;
            }

            $existing = Attendance::query()
                ->where('employee_id', $employee->id)
                ->where('attendance_date', '>=', $date)
                ->where('attendance_date', '<', $day->copy()->addDay()->toDateString())
                ->first();

            if ($existing === null) {
                Attendance::create([
                    'employee_id' => $employee->id,
                    'shift_id' => $this->shifts->assignmentFor($employee, $day)?->shift_id,
                    'leave_request_id' => $leave->id,
                    'attendance_date' => $date,
                    'status' => $leave->type->value,
                ]);
            } elseif ($existing->status === AttendanceStatus::Absent) {
                $existing->update(['status' => $leave->type->value, 'leave_request_id' => $leave->id]);
            }
            // Sudah tercatat hadir: biarkan, karyawan memang masuk.
        }
    }

    private function revokeFromAttendance(LeaveRequest $leave): void
    {
        $today = today();

        Attendance::query()->where('leave_request_id', $leave->id)->get()->each(function (Attendance $attendance) use ($today) {
            if ($attendance->attendance_date->lt($today)) {
                $attendance->update(['status' => AttendanceStatus::Absent->value, 'leave_request_id' => null]);
            } else {
                $attendance->delete();
            }
        });
    }

    private function afterDecision(LeaveRequest $leave, User $approver, string $verb, string $action): void
    {
        $employee = $leave->employee->loadMissing('user');

        ActivityLogger::log($action, $leave, ['name' => $employee->user?->name]);

        $message = "Pengajuan {$leave->type->label()} {$leave->start_date->translatedFormat('d M Y')}"
            .($leave->end_date->ne($leave->start_date) ? ' - '.$leave->end_date->translatedFormat('d M Y') : '')
            ." {$verb} oleh {$approver->name}.";

        if (filled($leave->decision_note)) {
            $message .= " Catatan: {$leave->decision_note}";
        }

        $employee->user?->notify(new GeneralNotice(
            "Pengajuan {$verb}",
            $message,
            route('leaves.show', $leave, absolute: false),
        ));
    }

    /**
     * Atasan langsung dan HRD (Admin juga bila pemohon sendiri HRD/Admin), kecuali pemohon.
     */
    private function notifyApprovers(LeaveRequest $leave): void
    {
        $requester = $leave->employee;
        $roles = [Role::Hrd->value];
        if ($requester->user?->hasRole(Role::Hrd, Role::Admin)) {
            $roles[] = Role::Admin->value;
        }

        $recipients = User::query()->where('is_active', true)->whereIn('role', $roles)->get();

        if ($requester->supervisor_id && ($supervisor = Employee::query()->with('user')->find($requester->supervisor_id)?->user)) {
            $recipients->push($supervisor);
        }

        $recipients = $recipients->unique('id')->reject(fn (User $user) => $user->id === $requester->user_id);

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new GeneralNotice(
            "Pengajuan {$leave->type->label()} baru",
            "{$requester->user?->name} mengajukan {$leave->type->label()} {$leave->start_date->translatedFormat('d M Y')}"
                .($leave->end_date->ne($leave->start_date) ? ' - '.$leave->end_date->translatedFormat('d M Y') : '')
                ." ({$leave->total_days} hari kerja).",
            route('leaves.show', $leave, absolute: false),
        ));
    }

    private function discard(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
