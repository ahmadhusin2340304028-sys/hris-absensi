<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case Late = 'late';
    case Leave = 'leave';
    case Permission = 'permission';
    case Sick = 'sick';
    case Absent = 'absent';
    case Holiday = 'holiday';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Hadir',
            self::Late => 'Terlambat',
            self::Leave => 'Cuti',
            self::Permission => 'Izin',
            self::Sick => 'Sakit',
            self::Absent => 'Alpha',
            self::Holiday => 'Libur',
        };
    }
}
