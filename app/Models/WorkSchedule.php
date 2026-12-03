<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WorkSchedule extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'work_days'];

    protected function casts(): array
    {
        return ['work_days' => 'array'];
    }

    public function isWorkingDay(int $isoWeekday): bool
    {
        return in_array($isoWeekday, $this->work_days ?? [], true);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeShift::class);
    }

    /** Ringkas hari kerja, contoh "Sen–Jum" atau "Sen, Rab, Jum". */
    public function daysLabel(): string
    {
        $names = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
        $days = collect($this->work_days ?? [])->map(fn ($d) => (int) $d)->unique()->sort()->values()->all();
        $parts = [];

        for ($i = 0, $n = count($days); $i < $n; $i = $j + 1) {
            for ($j = $i; $j + 1 < $n && $days[$j + 1] === $days[$j] + 1; $j++) {
            }

            $parts[] = $j - $i >= 2
                ? $names[$days[$i]].'–'.$names[$days[$j]]
                : implode(', ', array_map(fn ($d) => $names[$d], array_slice($days, $i, $j - $i + 1)));
        }

        return $parts === [] ? '-' : implode(', ', $parts);
    }
}
