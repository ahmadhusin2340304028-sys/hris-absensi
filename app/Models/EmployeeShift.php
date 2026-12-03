<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeShift extends Model
{
    protected $fillable = [
        'employee_id',
        'department_id',
        'shift_id',
        'work_schedule_id',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function workSchedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class);
    }

    /** Nama target penugasan untuk tampilan. */
    public function targetLabel(): string
    {
        return $this->employee_id
            ? ($this->employee?->user?->name ?? 'Karyawan')
            : 'Departemen '.($this->department?->name ?? '-');
    }

    /**
     * @return array{0: string, 1: string} label dan nada warna
     */
    public function statusOn(CarbonInterface $date): array
    {
        $day = $date->copy()->startOfDay();

        if ($this->effective_from->gt($day)) {
            return ['Mendatang', 'info'];
        }

        if ($this->effective_to && $this->effective_to->lt($day)) {
            return ['Berakhir', 'secondary'];
        }

        return ['Berjalan', 'success'];
    }
}
