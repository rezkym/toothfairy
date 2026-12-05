<?php

namespace App\Enums;

enum AssignmentStatus: string
{
    case PendingConfiguration = 'pending_configuration';
    case Active = 'active';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::PendingConfiguration => 'Perlu Konfigurasi',
            self::Active => 'Aktif',
            self::Revoked => 'Dicabut',
        };
    }
}
