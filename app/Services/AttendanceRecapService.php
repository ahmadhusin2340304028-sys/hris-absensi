<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rekap kehadiran dalam cakupan pengguna (Admin/HRD: semua, Manager: timnya).
 * Dipakai ulang oleh modul laporan.
 */
class AttendanceRecapService
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly ShiftResolver $shifts,
    ) {
    }

    /**
     * Rekap harian: satu baris per karyawan pada satu tanggal.
     *
     * @param  array<string, mixed>  $filters  q, department_id, status (nilai AttendanceStatus atau "none")
     */
    public function daily(User $user, CarbonInterface $date, array $filters = []): LengthAwarePaginator
    {
        $status = $filters['status'] ?? null;

        $page = $this->employees($user, $date, $date, $filters)
            ->with(['attendances' => fn ($q) => $this->onRange($q, $date, $date)])
            ->when($status === 'none', fn ($q) => $q->whereDoesntHave('attendances', fn ($a) => $this->onRange($a, $date, $date)))
            ->when(AttendanceStatus::tryFrom((string) $status), fn ($q, $s) => $q->whereHas('attendances', fn ($a) => $this
                ->onRange($a, $date, $date)->where('status', $s->value)))
            ->paginate(15)
            ->withQueryString();

        // Hari kerja seluruh baris dihitung sekaligus (bukan satu query per karyawan).
        $working = $this->shifts->workingEmployeeIds($page->getCollection(), $date);

        $page->getCollection()->transform(function (Employee $employee) use ($working) {
            $employee->setAttribute('day_attendance', $employee->attendances->first());
            $employee->setAttribute('is_working_day', in_array($employee->id, $working, true));

            return $employee;
        });

        return $page;
    }

    /**
     * Ringkasan per karyawan untuk rentang tanggal (mingguan, bulanan, atau bebas).
     *
     * @param  array<string, mixed>  $filters  q, department_id
     */
    public function summary(User $user, CarbonInterface $from, CarbonInterface $to, array $filters = []): LengthAwarePaginator
    {
        $page = $this->employees($user, $from, $to, $filters)->paginate(15)->withQueryString();

        $rows = Attendance::query()->toBase()
            ->selectRaw('employee_id, status, count(*) as total, sum(late_minutes) as late_minutes, sum(work_minutes) as work_minutes, sum(overtime_minutes) as overtime_minutes')
            ->whereIn('employee_id', $page->getCollection()->pluck('id'))
            ->where('attendance_date', '>=', $from->toDateString())
            ->where('attendance_date', '<', $to->copy()->addDay()->toDateString())
            ->groupBy('employee_id', 'status')
            ->get()
            ->groupBy('employee_id');

        $page->getCollection()->transform(function (Employee $employee) use ($rows) {
            $stats = [
                'present' => 0, 'late' => 0, 'leave' => 0, 'permission' => 0, 'sick' => 0, 'absent' => 0,
                'late_minutes' => 0, 'work_minutes' => 0, 'overtime_minutes' => 0,
            ];

            foreach ($rows->get($employee->id, collect()) as $row) {
                $stats[$row->status] = ($stats[$row->status] ?? 0) + (int) $row->total;
                $stats['late_minutes'] += (int) $row->late_minutes;
                $stats['work_minutes'] += (int) $row->work_minutes;
                $stats['overtime_minutes'] += (int) $row->overtime_minutes;
            }

            $employee->setAttribute('stats', $stats);

            return $employee;
        });

        return $page;
    }

    private function employees(User $user, CarbonInterface $from, CarbonInterface $to, array $filters): Builder
    {
        $search = trim((string) ($filters['q'] ?? ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        return $this->dashboard->scopedEmployees($user)
            ->where('join_date', '<', $to->copy()->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $from->toDateString()))
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('employee_number', 'like', $like)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like))))
            ->with(['user:id,name', 'department:id,name'])
            ->orderBy('employee_number');
    }

    private function onRange($query, CarbonInterface $from, CarbonInterface $to)
    {
        return $query
            ->where('attendance_date', '>=', $from->toDateString())
            ->where('attendance_date', '<', $to->copy()->addDay()->toDateString());
    }
}
