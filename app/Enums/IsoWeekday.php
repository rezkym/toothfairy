<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/** Hari dalam seminggu menurut ISO 8601 (1 = Senin … 7 = Minggu), sama dengan `day_of_week` jadwal praktik dan jam buka. */
enum IsoWeekday: int
{
    case Monday = 1;
    case Tuesday = 2;
    case Wednesday = 3;
    case Thursday = 4;
    case Friday = 5;
    case Saturday = 6;
    case Sunday = 7;

    /** Kunci tetap untuk catatan audit (`monday` … `sunday`); labelnya ada di `lang/id/audit-log.php`. */
    public function key(): string
    {
        return strtolower($this->name);
    }

    /** Nama hari untuk teks petugas dalam bahasa aplikasi, mis. "Senin" (design/05-ux-writing.md §15). */
    public function label(): string
    {
        return CarbonImmutable::now()->isoWeekday($this->value)->translatedFormat('l');
    }

    /** @return list<int> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
