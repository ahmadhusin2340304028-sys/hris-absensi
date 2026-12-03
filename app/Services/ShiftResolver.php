<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\Holiday;
use App\Models\Shift;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;

/**
 * Menentukan shift dan jadwal kerja seorang karyawan pada suatu tanggal.
 * Penugasan per karyawan mengalahkan penugasan per departemen.
 */
class ShiftResolver
{
    /** @var array<string, bool> */
    private array $holidayCache = [];

    public function assignmentFor(Employee $employee, CarbonInterface $date): ?EmployeeShift
    {
        $day = $date->toDateString();
        $nextDay = $date->copy()->addDay()->toDateString();

        $query = EmployeeShift::query()
            ->with(['shift', 'workSchedule'])
            ->where('effective_from', '<', $nextDay)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day))
            ->orderByDesc('effective_from')
            ->orderByDesc('id');

        return (clone $query)->where('employee_id', $employee->id)->first()
            ?? (clone $query)->whereNull('employee_id')->where('department_id', $employee->department_id)->first();
    }

    public function isHoliday(CarbonInterface $date): bool
    {
        $day = $date->toDateString();

        return $this->holidayCache[$day] ??= Holiday::query()
            ->where('holiday_date', '>=', $day)
            ->where('holiday_date', '<', $date->copy()->addDay()->toDateString())
            ->exists();
    }

    public function assignmentWorksOn(?EmployeeShift $assignment, CarbonInterface $date): bool
    {
        return $assignment?->shift !== null
            && $assignment->workSchedule !== null
            && $assignment->workSchedule->isWorkingDay($date->isoWeekday())
            && ! $this->isHoliday($date);
    }

    public function isWorkingDay(Employee $employee, CarbonInterface $date): bool
    {
        return $this->assignmentWorksOn($this->assignmentFor($employee, $date), $date);
    }

    /**
     * Id karyawan (dari koleksi) yang wajib bekerja pada tanggal tertentu,
     * dihitung sekaligus agar tidak ada query per karyawan.
     *
     * @param  Collection<int, Employee>  $employees  butuh atribut id dan department_id
     * @return array<int, int>
     */
    public function workingEmployeeIds(Collection $employees, CarbonInterface $date): array
    {
        if ($employees->isEmpty() || $this->isHoliday($date)) {
            return [];
        }

        $day = $date->toDateString();

        $assignments = EmployeeShift::query()
            ->with(['shift', 'workSchedule'])
            ->where('effective_from', '<', $date->copy()->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day))
            ->where(fn ($q) => $q
                ->whereIn('employee_id', $employees->pluck('id'))
                ->orWhereIn('department_id', $employees->pluck('department_id')->unique()))
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        // Urut naik: penugasan dengan tanggal mulai terbaru menimpa yang lama.
        $byEmployee = [];
        $byDepartment = [];
        foreach ($assignments as $assignment) {
            if ($assignment->employee_id) {
                $byEmployee[$assignment->employee_id] = $assignment;
            } else {
                $byDepartment[$assignment->department_id] = $assignment;
            }
        }

        return $employees
            ->filter(fn (Employee $employee) => $this->assignmentWorksOn(
                $byEmployee[$employee->id] ?? $byDepartment[$employee->department_id] ?? null,
                $date,
            ))
            ->pluck('id')
            ->all();
    }

    /**
     * Tanggal hari kerja seorang karyawan dalam rentang (inklusif), dengan memperhitungkan
     * penugasan shift, jadwal kerja, dan hari libur. Dihitung sekaligus tanpa query per hari.
     *
     * @return array<int, string> daftar tanggal Y-m-d
     */
    public function workingDates(Employee $employee, CarbonInterface $from, CarbonInterface $to): array
    {
        $first = $from->copy()->startOfDay();
        $last = $to->copy()->startOfDay();

        if ($last->lt($first)) {
            return [];
        }

        $assignments = EmployeeShift::query()
            ->with(['shift', 'workSchedule'])
            ->where('effective_from', '<', $last->copy()->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $first->toDateString()))
            ->where(fn ($q) => $q
                ->where('employee_id', $employee->id)
                ->orWhere(fn ($w) => $w->whereNull('employee_id')->where('department_id', $employee->department_id)))
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        $holidays = Holiday::query()
            ->where('holiday_date', '>=', $first->toDateString())
            ->where('holiday_date', '<', $last->copy()->addDay()->toDateString())
            ->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->holiday_date->toDateString() => true]);

        $dates = [];

        for ($day = $first->copy(); $day->lte($last); $day->addDay()) {
            $covering = $assignments->filter(fn (EmployeeShift $a) => $a->effective_from->lte($day)
                && ($a->effective_to === null || $a->effective_to->gte($day)));

            // Urut naik: yang terakhir memiliki tanggal mulai terbaru. Karyawan mengalahkan departemen.
            $assignment = $covering->whereNotNull('employee_id')->last() ?? $covering->whereNull('employee_id')->last();

            if ($assignment?->shift !== null
                && $assignment->workSchedule?->isWorkingDay($day->isoWeekday())
                && ! $holidays->has($day->toDateString())) {
                $dates[] = $day->toDateString();
            }
        }

        return $dates;
    }

    /**
     * Jam mulai dan selesai shift untuk tanggal mulai shift tertentu.
     *
     * @return array{start: Carbon, end: Carbon}
     */
    public function window(Shift $shift, CarbonInterface $date): array
    {
        $day = $date->toDateString();
        $start = Carbon::parse("{$day} {$shift->start_time}");
        $end = Carbon::parse("{$day} {$shift->end_time}");

        if ($shift->is_overnight || $end->lte($start)) {
            $end->addDay();
        }

        return ['start' => $start, 'end' => $end];
    }
}
