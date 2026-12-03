<?php

namespace App\Models;

use App\Enums\EmploymentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'department_id',
        'position_id',
        'supervisor_id',
        'employee_number',
        'id_number',
        'phone',
        'address',
        'birth_date',
        'gender',
        'employment_status',
        'join_date',
        'end_date',
        'leave_quota',
        'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'join_date' => 'date',
            'end_date' => 'date',
            'employment_status' => EmploymentStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supervisor_id');
    }

    public function subordinates(): HasMany
    {
        return $this->hasMany(self::class, 'supervisor_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function employeeShifts(): HasMany
    {
        return $this->hasMany(EmployeeShift::class);
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(AttendanceLocation::class, 'employee_locations', 'employee_id', 'location_id');
    }

    /**
     * Karyawan yang masih aktif bekerja pada tanggal tertentu.
     */
    public function scopeActiveOn(Builder $query, CarbonInterface $date): Builder
    {
        return $query
            ->where('join_date', '<', $date->copy()->addDay()->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $date->toDateString()));
    }
}
