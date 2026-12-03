<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Hrd = 'hrd';
    case Manager = 'manager';
    case Employee = 'employee';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Hrd => 'HRD',
            self::Manager => 'Manager',
            self::Employee => 'Karyawan',
        };
    }
}
