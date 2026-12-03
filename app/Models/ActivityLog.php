<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'properties', 'ip_address'];

    protected function casts(): array
    {
        return ['properties' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Kalimat ringkas untuk feed aktivitas, contoh: "menambahkan departemen Keuangan".
     */
    public function getSentenceAttribute(): string
    {
        $name = $this->properties['name'] ?? null;
        $suffix = $name ? " {$name}" : '';

        return match ($this->action) {
            'auth.login' => 'masuk ke aplikasi',
            'department.created' => 'menambahkan departemen'.$suffix,
            'department.updated' => 'memperbarui departemen'.$suffix,
            'department.deleted' => 'menghapus departemen'.$suffix,
            'position.created' => 'menambahkan jabatan'.$suffix,
            'position.updated' => 'memperbarui jabatan'.$suffix,
            'position.deleted' => 'menghapus jabatan'.$suffix,
            'location.created' => 'menambahkan lokasi absensi'.$suffix,
            'location.updated' => 'memperbarui lokasi absensi'.$suffix,
            'location.deleted' => 'menghapus lokasi absensi'.$suffix,
            'shift.created' => 'menambahkan shift'.$suffix,
            'shift.updated' => 'memperbarui shift'.$suffix,
            'shift.deleted' => 'menghapus shift'.$suffix,
            'schedule.created' => 'menambahkan jadwal kerja'.$suffix,
            'schedule.updated' => 'memperbarui jadwal kerja'.$suffix,
            'schedule.deleted' => 'menghapus jadwal kerja'.$suffix,
            'holiday.created' => 'menambahkan hari libur'.$suffix,
            'holiday.updated' => 'memperbarui hari libur'.$suffix,
            'holiday.deleted' => 'menghapus hari libur'.$suffix,
            'assignment.created' => 'menambahkan penugasan shift'.$suffix,
            'assignment.updated' => 'memperbarui penugasan shift'.$suffix,
            'assignment.deleted' => 'menghapus penugasan shift'.$suffix,
            'leave.submitted' => 'mengajukan cuti/izin/sakit'.$suffix,
            'leave.approved' => 'menyetujui pengajuan'.$suffix,
            'leave.rejected' => 'menolak pengajuan'.$suffix,
            'leave.cancelled' => 'membatalkan pengajuan'.$suffix,
            'report.exported' => 'mengekspor'.$suffix,
            'employee.created' => 'menambahkan karyawan'.$suffix,
            'employee.updated' => 'memperbarui data karyawan'.$suffix,
            'employee.deleted' => 'menghapus karyawan'.$suffix,
            default => $this->action,
        };
    }
}
