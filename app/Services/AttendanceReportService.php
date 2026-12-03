<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\ReportType;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sumber tunggal data laporan: tampilan layar, Excel, dan PDF memakai baris yang sama
 * (urutan kolom mengikuti ReportType::headings). Riwayat karyawan yang sudah dihapus tetap ikut.
 */
class AttendanceReportService
{
    private const ABSENCE_STATUSES = ['absent', 'leave', 'permission', 'sick'];

    public function __construct(private readonly DashboardService $dashboard)
    {
    }

    /**
     * Karyawan dalam cakupan pengguna yang cocok dengan filter dan pernah aktif pada periode itu.
     */
    public function employees(User $user, ReportFilters $filters): Builder
    {
        $like = '%'.addcslashes($filters->search, '%_\\').'%';

        return $this->dashboard->scopedEmployees($user)
            ->withTrashed()
            ->where('join_date', '<', $filters->to->copy()->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $filters->from->toDateString()))
            ->when($filters->departmentId, fn ($q, $id) => $q->where('department_id', $id))
            ->when($filters->employeeId, fn ($q, $id) => $q->where('employees.id', $id))
            ->when($filters->search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('employee_number', 'like', $like)
                ->orWhereHas('user', fn ($u) => $u->withTrashed()->where('name', 'like', $like))))
            ->with([
                'user' => fn ($q) => $q->withTrashed(),
                'department' => fn ($q) => $q->withTrashed(),
            ]);
    }

    /**
     * Rekap per karyawan: satu baris (nilai berurutan sesuai heading) untuk setiap karyawan.
     *
     * @return Collection<int, array<int, string|int>>
     */
    public function summaryRows(User $user, ReportFilters $filters): Collection
    {
        $employees = $this->employees($user, $filters)->orderBy('employee_number')->get();

        $stats = $this->range($this->attendances(), $filters)->toBase()
            ->selectRaw('employee_id, status, count(*) as total, sum(late_minutes) as late_minutes, sum(work_minutes) as work_minutes, sum(overtime_minutes) as overtime_minutes')
            ->whereIn('employee_id', $employees->modelKeys())
            ->groupBy('employee_id', 'status')
            ->get()
            ->groupBy('employee_id');

        return $employees->map(function ($employee) use ($stats) {
            $count = fn (string $status) => (int) ($stats->get($employee->id)?->firstWhere('status', $status)->total ?? 0);
            $rows = $stats->get($employee->id, collect());

            return [
                $employee->employee_number,
                $employee->user?->name ?? '-',
                $employee->department?->name ?? '-',
                $count('present') + $count('late'),
                $count('late'),
                $count('permission'),
                $count('sick'),
                $count('leave'),
                $count('absent'),
                (int) $rows->sum('late_minutes'),
                (int) $rows->sum('work_minutes'),
                (int) $rows->sum('overtime_minutes'),
            ];
        })->values();
    }

    /**
     * Query rincian (keterlambatan, ketidakhadiran, lembur) berurutan dan siap dipaginasi atau diekspor.
     */
    public function detailQuery(User $user, ReportType $type, ReportFilters $filters): Builder
    {
        $query = $this->range($this->attendances(), $filters)
            ->whereIn('employee_id', $this->employees($user, $filters)->select('employees.id'))
            ->with([
                'employee' => fn ($q) => $q->withTrashed()->with([
                    'user' => fn ($u) => $u->withTrashed(),
                    'department' => fn ($d) => $d->withTrashed(),
                ]),
                'shift' => fn ($q) => $q->withTrashed(),
                'leaveRequest',
            ]);

        return match ($type) {
            ReportType::Lateness => $query->where('status', AttendanceStatus::Late->value)
                ->orderByDesc('attendance_date')->orderByDesc('late_minutes')->orderByDesc('id'),
            ReportType::Absence => $query->whereIn('status', in_array($filters->status, self::ABSENCE_STATUSES, true) ? [$filters->status] : self::ABSENCE_STATUSES)
                ->orderByDesc('attendance_date')->orderByDesc('id'),
            ReportType::Overtime => $query->where('overtime_minutes', '>', 0)
                ->orderByDesc('attendance_date')->orderByDesc('overtime_minutes')->orderByDesc('id'),
            default => throw new \InvalidArgumentException('Laporan rekap tidak memakai detailQuery.'),
        };
    }

    /**
     * @return array<int, string|int>
     */
    public function detailRow(ReportType $type, Attendance $attendance): array
    {
        $employee = $attendance->employee;
        $base = [
            $attendance->attendance_date->toDateString(),
            $employee?->employee_number ?? '-',
            $employee?->user?->name ?? '-',
            $employee?->department?->name ?? '-',
        ];

        return match ($type) {
            ReportType::Lateness => [...$base, $attendance->shift?->name ?? '-', $attendance->check_in_at?->format('H:i') ?? '-', (int) $attendance->late_minutes],
            ReportType::Absence => [...$base, $attendance->status->label(), $this->absenceNote($attendance)],
            ReportType::Overtime => [...$base, $attendance->shift?->name ?? '-', $attendance->check_in_at?->format('H:i') ?? '-', $attendance->check_out_at?->format('H:i') ?? '-', (int) $attendance->overtime_minutes],
            default => throw new \InvalidArgumentException('Laporan rekap tidak memakai detailRow.'),
        };
    }

    /**
     * Angka ringkasan di atas tabel.
     *
     * @return array<int, array{0: string, 1: int|string}>
     */
    public function detailTotals(ReportType $type, Builder $query): array
    {
        $base = (clone $query)->reorder();

        return match ($type) {
            ReportType::Lateness => (function () use ($base) {
                $count = (clone $base)->count();
                $minutes = (int) (clone $base)->sum('late_minutes');

                return [['Jumlah keterlambatan', $count], ['Total terlambat (menit)', $minutes], ['Rata-rata (menit)', $count > 0 ? (int) round($minutes / $count) : 0]];
            })(),
            ReportType::Absence => (function () use ($base) {
                $counts = (clone $base)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

                return [
                    ['Alpha', (int) ($counts['absent'] ?? 0)],
                    ['Cuti', (int) ($counts['leave'] ?? 0)],
                    ['Izin', (int) ($counts['permission'] ?? 0)],
                    ['Sakit', (int) ($counts['sick'] ?? 0)],
                ];
            })(),
            ReportType::Overtime => [
                ['Jumlah lembur', (clone $base)->count()],
                ['Total lembur (menit)', (int) (clone $base)->sum('overtime_minutes')],
                ['Karyawan berlembur', (int) (clone $base)->distinct()->count('employee_id')],
            ],
            default => [],
        };
    }

    /**
     * @param  Collection<int, array<int, string|int>>  $rows
     * @return array<int, array{0: string, 1: int}>
     */
    public function summaryTotals(Collection $rows): array
    {
        return [
            ['Karyawan', $rows->count()],
            ['Total hadir (hari)', (int) $rows->sum(3)],
            ['Total terlambat (kali)', (int) $rows->sum(4)],
            ['Total alpha (hari)', (int) $rows->sum(8)],
            ['Total lembur (menit)', (int) $rows->sum(11)],
        ];
    }

    private function attendances(): Builder
    {
        return Attendance::query();
    }

    private function range(Builder $query, ReportFilters $filters): Builder
    {
        return $query
            ->where('attendance_date', '>=', $filters->from->toDateString())
            ->where('attendance_date', '<', $filters->to->copy()->addDay()->toDateString());
    }

    private function absenceNote(Attendance $attendance): string
    {
        if ($attendance->leaveRequest && filled($attendance->leaveRequest->reason)) {
            return Str::limit($attendance->leaveRequest->reason, 120);
        }

        return $attendance->status === AttendanceStatus::Absent ? 'Tanpa keterangan' : '-';
    }
}
