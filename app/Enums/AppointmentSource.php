<?php

namespace App\Enums;

enum AppointmentSource: string
{
    case Online = 'online';
    case Offline = 'offline';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::Offline => 'Langsung (petugas)',
        };
    }

    /** Teks pendek untuk chip kartu kalender asisten [D-312 U3 (4)]; `label()` penuh dipakai di panel detail. */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::Offline => 'Langsung',
        };
    }
}
