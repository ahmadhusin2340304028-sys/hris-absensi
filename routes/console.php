<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Catat alpha untuk hari kerja kemarin. Jalankan scheduler: php artisan schedule:work
Schedule::command('attendance:mark-absent')->dailyAt('00:30');

// Hapus foto selfie yang melewati masa simpan (config attendance.selfie_retention_days).
Schedule::command('attendance:purge-selfies')->weeklyOn(0, '02:00');
