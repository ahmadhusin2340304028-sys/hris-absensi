<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ShiftAssignmentController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\WorkScheduleController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Ganti kata sandi sendiri
    Route::get('/profil/kata-sandi', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/profil/kata-sandi', [PasswordController::class, 'update'])->name('password.update');
    Route::get('/dashboard/grafik', [DashboardController::class, 'chart'])
        ->middleware('role:admin,hrd,manager')->name('dashboard.chart');

    Route::prefix('notifikasi')->name('notifications.')->group(function () {
        Route::post('/baca-semua', [NotificationController::class, 'readAll'])->name('read-all');
        Route::post('/{id}/baca', [NotificationController::class, 'read'])->name('read');
    });

    // Data master: Admin dan HRD
    Route::middleware('role:admin,hrd')->group(function () {
        Route::resource('departemen', DepartmentController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['departemen' => 'department'])
            ->names('departments');

        Route::resource('jabatan', PositionController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['jabatan' => 'position'])
            ->names('positions');

        Route::resource('lokasi-absensi', LocationController::class)
            ->except(['show'])
            ->parameters(['lokasi-absensi' => 'location'])
            ->names('locations');

        Route::resource('shift', ShiftController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->names('shifts');

        Route::resource('jadwal-kerja', WorkScheduleController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['jadwal-kerja' => 'schedule'])
            ->names('schedules');

        Route::resource('hari-libur', HolidayController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['hari-libur' => 'holiday'])
            ->names('holidays');

        Route::resource('karyawan', EmployeeController::class)
            ->except(['show'])
            ->parameters(['karyawan' => 'employee'])
            ->names('employees');
    });

    // Lihat profil dan foto: hak akses ditentukan EmployeePolicy (admin/hrd, manager untuk timnya, karyawan untuk dirinya).
    Route::get('/karyawan/{employee}', [EmployeeController::class, 'show'])->whereNumber('employee')->name('employees.show');
    Route::get('/karyawan/{employee}/foto', [EmployeeController::class, 'photo'])->whereNumber('employee')->name('employees.photo');

    // Penugasan shift: Admin, HRD, dan Manager (timnya saja; dibatasi oleh Policy dan request)
    Route::middleware('role:admin,hrd,manager')->group(function () {
        Route::resource('penugasan-shift', ShiftAssignmentController::class)
            ->except(['show'])
            ->parameters(['penugasan-shift' => 'assignment'])
            ->names('assignments');
    });

    // Cuti, izin, dan sakit
    Route::prefix('cuti')->name('leaves.')->group(function () {
        Route::get('/', [LeaveRequestController::class, 'index'])->name('index');
        Route::get('/ajukan', [LeaveRequestController::class, 'create'])->name('create');
        Route::get('/hitung', [LeaveRequestController::class, 'preview'])->name('preview');
        Route::post('/', [LeaveRequestController::class, 'store'])->middleware('throttle:uploads')->name('store');
        Route::get('/{leave}', [LeaveRequestController::class, 'show'])->whereNumber('leave')->name('show');
        Route::post('/{leave}/batal', [LeaveRequestController::class, 'cancel'])->whereNumber('leave')->name('cancel');
        Route::get('/{leave}/lampiran', [LeaveRequestController::class, 'attachment'])->whereNumber('leave')->name('attachment');
    });

    // Persetujuan: Admin, HRD, dan Manager (timnya saja; dibatasi oleh Policy)
    Route::middleware('role:admin,hrd,manager')->prefix('persetujuan')->name('approvals.')->group(function () {
        Route::get('/', [ApprovalController::class, 'index'])->name('index');
        Route::put('/{leave}/setujui', [ApprovalController::class, 'approve'])->whereNumber('leave')->name('approve');
        Route::put('/{leave}/tolak', [ApprovalController::class, 'reject'])->whereNumber('leave')->name('reject');
    });

    // Laporan: Admin, HRD, dan Manager (timnya saja)
    Route::middleware('role:admin,hrd,manager')->prefix('laporan')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/ekspor/{format}', [ReportController::class, 'export'])->whereIn('format', ['xlsx', 'pdf'])->middleware('throttle:exports')->name('export');
    });

    // Absensi
    Route::prefix('absensi')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::post('/check-in', [AttendanceController::class, 'checkIn'])->middleware('throttle:attendance')->name('attendance.check-in');
        Route::post('/check-out', [AttendanceController::class, 'checkOut'])->middleware('throttle:attendance')->name('attendance.check-out');
        Route::get('/riwayat', [AttendanceController::class, 'history'])->name('attendance.history');
        Route::get('/rekap', [AttendanceController::class, 'recap'])
            ->middleware('role:admin,hrd,manager')->name('attendance.recap');
        Route::get('/{attendance}/foto/{type}', [AttendanceController::class, 'photo'])
            ->whereNumber('attendance')->name('attendance.photo');
    });
});
