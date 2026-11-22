<?php

namespace App\Enums;

enum Dentition: string
{
    case Permanent = 'permanent';
    case Primary = 'primary';
    case Mixed = 'mixed';

    public function label(): string
    {
        return match ($this) {
            self::Permanent => 'Permanen',
            self::Primary => 'Susu',
            self::Mixed => 'Campuran',
        };
    }
}
