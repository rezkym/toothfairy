<?php

namespace App\Enums;

/** Zona waktu cabang: hanya tiga zona Indonesia [D-497]. */
enum BranchTimezone: string
{
    case Jakarta = 'Asia/Jakarta';
    case Makassar = 'Asia/Makassar';
    case Jayapura = 'Asia/Jayapura';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
