<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DashboardService
{
    private const STATUS_GROUPS = [
        'present' => 'present',
        'late' => 'late',
        'leave' => 'excused',
        'permission' => 'excused',
        'sick' => 'excused',
        'absent' => 'absent',
    ];

    private const GROUP_LABELS = [
        'present' => 'Hadir tepat waktu',
        'late' => 'Terlambat',
        'excused' => 'Izin, sakit, dan cuti',
        'absent' => 'Alpha',
    ];

    /** @var array<string, array<int, int>> */
    private array $expectedCache = [];

    public function __construct(
        private readonly WorkCalendar $calendar,
        private readonly ShiftResolver $shifts,
    ) {
    }

    /**
     * Karyawan dalam cakupan pengguna: Admin/HRD semua, Manager hanya timnya.
     */
    public function scopedEmployees(User $user): Builder
    {
        $query = Employee::query();

        return match ($user->role) {
            Role::Admin, Role::Hrd => $query,
            Role::Manager => $query->where('supervisor_id', $user->employee?->id ?? 0),
            default => $query->whereRaw('0 = 1'),
        };
    }

    /**
     * Ringkasan hari ini untuk Admin, HRD, dan Manager. Kewajiban hadir ditentukan
     * per karyawan dari penugasan shift dan jadwal kerjanya.
     *
     * @return array<string, mixed>
     */
    public function overview(User $user): array
    {
        $today = today();
        $nextDay = $today->copy()->addDay()->toDateString();
        $employees = $this->scopedEmployees($user)->activeOn($today);
        $ids = (clone $employees)->select('employees.id');
        $expected = $this->expectedIds($user, $today);

        $counts = Attendance::query()->toBase()
            ->selectRaw('status, count(*) as total')
            ->whereIn('employee_id', $ids)
            ->where('attendance_date', '>=', $today->toDateString())
            ->where('attendance_date', '<', $nextDay)
            ->groupBy('status')
            ->pluck('total', 'status');

        $recordedExpected = $expected === [] ? 0 : Attendance::query()
            ->whereIn('employee_id', $expected)
            ->where('attendance_date', '>=', $today->toDateString())
            ->where('attendance_date', '<', $nextDay)
            ->distinct()
            ->count('employee_id');

        $present = (int) ($counts['present'] ?? 0);
        $late = (int) ($counts['late'] ?? 0);
        $attended = $present + $late;
        $working = $expected !== [];

        return [
            'date' => $today,
            'working' => $working,
            'day_note' => $working ? null : ($this->calendar->nonWorkingReason($today) ?? 'Tidak ada karyawan yang dijadwalkan bekerja hari ini.'),
            'total' => (clone $employees)->count(),
            'expected' => count($expected),
            'attended' => $attended,
            'late' => $late,
            'excused' => (int) ($counts['permission'] ?? 0) + (int) ($counts['sick'] ?? 0),
            'leave' => (int) ($counts['leave'] ?? 0),
            'absent' => (int) ($counts['absent'] ?? 0),
            'not_yet' => max(0, count($expected) - $recordedExpected),
            'rate' => $working ? min(100, (int) round($attended / count($expected) * 100)) : 0,
            'pending_leaves' => LeaveRequest::query()
                ->where('status', LeaveStatus::Pending->value)
                ->whereIn('employee_id', $ids)
                ->count(),
        ];
    }

    /**
     * Karyawan yang wajib hadir hari ini tetapi belum punya catatan absensi.
     *
     * @return Collection<int, Employee>
     */
    public function notYetCheckedIn(User $user, int $limit = 8): Collection
    {
        $today = today();
        $expected = $this->expectedIds($user, $today);

        if ($expected === []) {
            return collect();
        }

        return $this->scopedEmployees($user)
            ->activeOn($today)
            ->whereIn('employees.id', $expected)
            ->whereDoesntHave('attendances', function ($query) use ($today) {
                $query->where('attendance_date', '>=', $today->toDateString())
                    ->where('attendance_date', '<', $today->copy()->addDay()->toDateString());
            })
            ->with(['user:id,name', 'department:id,name'])
            ->orderBy('employee_number')
            ->limit($limit)
            ->get();
    }

    /**
     * Id karyawan dalam cakupan pengguna yang wajib bekerja pada tanggal tertentu.
     *
     * @return array<int, int>
     */
    private function expectedIds(User $user, CarbonInterface $date): array
    {
        $key = $user->id.'|'.$date->toDateString();

        return $this->expectedCache[$key] ??= $this->shifts->workingEmployeeIds(
            $this->scopedEmployees($user)->activeOn($date)->get(['employees.id', 'employees.department_id']),
            $date,
        );
    }

    /**
     * Data grafik batang bertumpuk. range: daily (14 hari terakhir) atau monthly (6 bulan terakhir).
     *
     * @return array<string, mixed>
     */
    public function chart(User $user, string $range = 'daily'): array
    {
        $ttl = (int) config('dashboard.chart_cache_seconds', 60);

        if ($ttl <= 0) {
            return $this->buildChart($user, $range);
        }

        return Cache::remember(
            "dashboard.chart.{$user->id}.{$range}.".today()->toDateString(),
            $ttl,
            fn () => $this->buildChart($user, $range),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildChart(User $user, string $range): array
    {
        $today = today();
        $monthly = $range === 'monthly';
        $from = $monthly
            ? $today->copy()->startOfMonth()->subMonths(5)
            : $today->copy()->subDays(13);

        $rows = Attendance::query()->toBase()
            ->select('attendance_date', 'status')
            ->selectRaw('count(*) as total')
            ->whereIn('employee_id', $this->scopedEmployees($user)->select('employees.id'))
            ->where('attendance_date', '>=', $from->toDateString())
            ->where('attendance_date', '<', $today->copy()->addDay()->toDateString())
            ->groupBy('attendance_date', 'status')
            ->get();

        $buckets = [];
        foreach ($rows as $row) {
            $group = self::STATUS_GROUPS[$row->status] ?? null;
            if ($group === null) {
                continue;
            }
            $date = substr((string) $row->attendance_date, 0, 10);
            $key = $monthly ? substr($date, 0, 7) : $date;
            $buckets[$key][$group] = ($buckets[$key][$group] ?? 0) + (int) $row->total;
        }

        $keys = [];
        $labels = [];

        if ($monthly) {
            for ($month = $from->copy(); $month->lte($today); $month->addMonthNoOverflow()) {
                $keys[] = $month->format('Y-m');
                $labels[] = $month->translatedFormat('M Y');
            }
        } else {
            foreach ($this->calendar->workingDays($from, $today) as $day) {
                $keys[] = $day->toDateString();
                $labels[] = $day->translatedFormat('d M');
            }
        }

        $datasets = [];
        $grand = 0;
        foreach (self::GROUP_LABELS as $group => $label) {
            $data = array_map(fn (string $key) => (int) ($buckets[$key][$group] ?? 0), $keys);
            $grand += array_sum($data);
            $datasets[] = ['key' => $group, 'label' => $label, 'data' => $data];
        }

        return [
            'range' => $range,
            'labels' => $labels,
            'datasets' => $datasets,
            'total' => $grand,
        ];
    }

    /**
     * Ringkasan pribadi untuk role Karyawan.
     *
     * @return array<string, mixed>
     */
    public function personal(User $user): array
    {
        $employee = $user->employee;

        if (! $employee) {
            return ['employee' => null];
        }

        $today = today();
        $assignment = $this->shifts->assignmentFor($employee, $today);
        $working = $this->shifts->assignmentWorksOn($assignment, $today);
        $monthStart = $today->copy()->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();

        $monthCounts = $employee->attendances()->toBase()
            ->selectRaw('status, count(*) as total')
            ->where('attendance_date', '>=', $monthStart->toDateString())
            ->where('attendance_date', '<', $nextMonth->toDateString())
            ->groupBy('status')
            ->pluck('total', 'status');

        $yearStart = $today->copy()->startOfYear();
        $usedLeave = (int) LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', LeaveType::Leave->value)
            ->where('status', LeaveStatus::Approved->value)
            ->where('start_date', '>=', $yearStart->toDateString())
            ->where('start_date', '<', $yearStart->copy()->addYear()->toDateString())
            ->sum('total_days');

        return [
            'employee' => $employee,
            'today_attendance' => $employee->attendances()
                ->where('attendance_date', '>=', $today->toDateString())
                ->where('attendance_date', '<', $today->copy()->addDay()->toDateString())
                ->first(),
            'working_today' => $working,
            'day_note' => $working ? null : ($assignment?->shift
                ? ($this->calendar->nonWorkingReason($today) ?? 'Hari ini bukan hari kerja Anda.')
                : 'Belum ada jadwal kerja untuk Anda.'),
            'month_attended' => (int) ($monthCounts['present'] ?? 0) + (int) ($monthCounts['late'] ?? 0),
            'month_late' => (int) ($monthCounts['late'] ?? 0),
            'leave_quota' => (int) $employee->leave_quota,
            'leave_remaining' => max(0, (int) $employee->leave_quota - $usedLeave),
            'recent' => $employee->attendances()->latest('attendance_date')->limit(7)->get(),
        ];
    }

    /**
     * Aktivitas terbaru, hanya untuk Admin dan HRD.
     *
     * @return Collection<int, ActivityLog>
     */
    public function recentActivities(User $user, int $limit = 8): Collection
    {
        if (! $user->hasRole(Role::Admin, Role::Hrd)) {
            return collect();
        }

        return ActivityLog::query()->with('user:id,name')->latest('id')->limit($limit)->get();
    }
}
