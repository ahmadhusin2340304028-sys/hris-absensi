<?php

namespace App\Enums;

enum LeaveType: string
{
    case Leave = 'leave';
    case Permission = 'permission';
    case Sick = 'sick';

    public function label(): string
    {
        return match ($this) {
            self::Leave => 'Cuti',
            self::Permission => 'Izin',
            self::Sick => 'Sakit',
        };
    }
}
