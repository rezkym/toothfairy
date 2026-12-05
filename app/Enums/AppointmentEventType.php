<?php

namespace App\Enums;

enum AppointmentEventType: string
{
    case StatusChanged = 'status_changed';
    case Reordered = 'reordered';

    public function label(): string
    {
        return match ($this) {
            self::StatusChanged => 'Status berubah',
            self::Reordered => 'Urutan diubah',
        };
    }
}
