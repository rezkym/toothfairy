<?php

namespace App\Enums;

enum ConsentType: string
{
    case PrivacyNotice = 'privacy_notice';

    public function label(): string
    {
        return match ($this) {
            self::PrivacyNotice => 'Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi',
        };
    }
}
