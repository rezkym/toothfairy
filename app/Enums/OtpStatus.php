<?php

namespace App\Enums;

enum OtpStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Used = 'used';
    case Expired = 'expired';
    case Locked = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu',
            self::Verified => 'Terverifikasi',
            self::Used => 'Terpakai',
            self::Expired => 'Kedaluwarsa',
            self::Locked => 'Terkunci',
        };
    }
}
