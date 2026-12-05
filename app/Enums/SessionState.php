<?php

namespace App\Enums;

enum SessionState: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Dibuka',
            self::Closed => 'Ditutup',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
