<?php

namespace App\Enums;

enum DelegationStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Revoked => 'Dicabut',
        };
    }
}
