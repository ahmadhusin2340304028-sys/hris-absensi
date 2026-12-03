<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Services\AttendanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeOldSelfies extends Command
{
    protected $signature = 'attendance:purge-selfies {--days= : Hapus foto selfie lebih lama dari sekian hari (bawaan: config attendance.selfie_retention_days)}';

    protected $description = 'Hapus foto selfie absensi yang melewati masa simpan (data absensinya tetap ada).';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('attendance.selfie_retention_days'));

        if ($days <= 0) {
            $this->info('Masa simpan foto tidak dibatasi. Tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $cutoff = today()->subDays($days)->toDateString();
        $disk = Storage::disk(AttendanceService::DISK);
        $files = 0;
        $records = 0;

        Attendance::query()
            ->where('attendance_date', '<', $cutoff)
            ->where(fn ($q) => $q->whereNotNull('check_in_photo')->orWhereNotNull('check_out_photo'))
            ->chunkById(200, function ($attendances) use ($disk, &$files, &$records) {
                foreach ($attendances as $attendance) {
                    foreach (['check_in_photo', 'check_out_photo'] as $column) {
                        if ($attendance->{$column}) {
                            $disk->delete($attendance->{$column});
                            $files++;
                        }
                    }

                    $attendance->update(['check_in_photo' => null, 'check_out_photo' => null]);
                    $records++;
                }
            });

        $this->info("{$files} foto dihapus dari {$records} catatan (lebih lama dari {$days} hari).");

        return self::SUCCESS;
    }
}
