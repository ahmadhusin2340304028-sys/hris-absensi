<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\WorkSchedule;
use Carbon\CarbonInterface;

/**
 * Kalender kerja sederhana: hari kerja = gabungan hari kerja semua jadwal,
 * dikurangi hari libur. Pada tahap shift (10) diganti penentuan per karyawan.
 */
class WorkCalendar
{
    /** @var array<int, int>|null */
    private ?array $weekdays = null;

    /** @var array<string, string>|null tanggal => nama hari libur */
    private ?array $holidays = null;

    public function isWorkingDay(CarbonInterface $date): bool
    {
        return in_array($date->isoWeekday(), $this->weekdays(), true)
            && ! isset($this->holidays()[$date->toDateString()]);
    }

    public function nonWorkingReason(CarbonInterface $date): ?string
    {
        if ($name = ($this->holidays()[$date->toDateString()] ?? null)) {
            return "Hari libur: {$name}.";
        }

        if (! in_array($date->isoWeekday(), $this->weekdays(), true)) {
            return 'Bukan hari kerja.';
        }

        return null;
    }

    /**
     * @return array<int, CarbonInterface>
     */
    public function workingDays(CarbonInterface $from, CarbonInterface $to): array
    {
        $days = [];

        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            if ($this->isWorkingDay($day)) {
                $days[] = $day->copy();
            }
        }

        return $days;
    }

    /** @return array<int, int> */
    private function weekdays(): array
    {
        if ($this->weekdays === null) {
            $days = WorkSchedule::query()->get()
                ->flatMap(fn (WorkSchedule $schedule) => $schedule->work_days ?? [])
                ->map(fn ($day) => (int) $day)
                ->unique()
                ->values()
                ->all();

            $this->weekdays = $days === [] ? [1, 2, 3, 4, 5] : $days;
        }

        return $this->weekdays;
    }

    /** @return array<string, string> */
    private function holidays(): array
    {
        return $this->holidays ??= Holiday::query()->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->holiday_date->toDateString() => $holiday->name])
            ->all();
    }
}
