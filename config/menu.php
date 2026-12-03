<?php

/*
 | Menu sidebar. Item tanpa route yang terdaftar tampil nonaktif ("Segera").
 | LayoutTest memastikan semua item di sini menunjuk route yang ada.
 | roles: ['*'] = semua role.
 */
return [
    [
        'title' => 'Utama',
        'items' => [
            ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'route' => 'dashboard', 'roles' => ['*']],
        ],
    ],
    [
        'title' => 'Kehadiran',
        'items' => [
            ['label' => 'Absen hari ini', 'icon' => 'bi-geo-alt', 'route' => 'attendance.index', 'active' => 'attendance.index', 'roles' => ['*']],
            ['label' => 'Riwayat kehadiran', 'icon' => 'bi-clock-history', 'route' => 'attendance.history', 'roles' => ['*']],
            ['label' => 'Rekap tim', 'icon' => 'bi-people', 'route' => 'attendance.recap', 'roles' => ['admin', 'hrd', 'manager']],
            ['label' => 'Penugasan shift', 'icon' => 'bi-calendar2-range', 'route' => 'assignments.index', 'active' => 'assignments.*', 'roles' => ['admin', 'hrd', 'manager']],
        ],
    ],
    [
        'title' => 'Pengajuan',
        'items' => [
            ['label' => 'Cuti dan izin', 'icon' => 'bi-calendar2-check', 'route' => 'leaves.index', 'active' => 'leaves.*', 'roles' => ['*']],
            ['label' => 'Persetujuan', 'icon' => 'bi-check2-square', 'route' => 'approvals.index', 'active' => 'approvals.*', 'roles' => ['admin', 'hrd', 'manager']],
        ],
    ],
    [
        'title' => 'Data master',
        'items' => [
            ['label' => 'Karyawan', 'icon' => 'bi-person-vcard', 'route' => 'employees.index', 'active' => 'employees.*', 'roles' => ['admin', 'hrd']],
            ['label' => 'Departemen', 'icon' => 'bi-diagram-3', 'route' => 'departments.index', 'active' => 'departments.*', 'roles' => ['admin', 'hrd']],
            ['label' => 'Jabatan', 'icon' => 'bi-award', 'route' => 'positions.index', 'active' => 'positions.*', 'roles' => ['admin', 'hrd']],
            ['label' => 'Lokasi absensi', 'icon' => 'bi-pin-map', 'route' => 'locations.index', 'active' => 'locations.*', 'roles' => ['admin', 'hrd']],
            ['label' => 'Shift', 'icon' => 'bi-clock', 'route' => 'shifts.index', 'active' => 'shifts.*', 'roles' => ['admin', 'hrd']],
            ['label' => 'Jadwal kerja', 'icon' => 'bi-calendar-week', 'route' => 'schedules.index', 'active' => 'schedules.*', 'roles' => ['admin', 'hrd']],
            ['label' => 'Hari libur', 'icon' => 'bi-calendar-event', 'route' => 'holidays.index', 'active' => 'holidays.*', 'roles' => ['admin', 'hrd']],
        ],
    ],
    [
        'title' => 'Laporan',
        'items' => [
            ['label' => 'Laporan kehadiran', 'icon' => 'bi-file-earmark-bar-graph', 'route' => 'reports.index', 'active' => 'reports.*', 'roles' => ['admin', 'hrd', 'manager']],
        ],
    ],
];
