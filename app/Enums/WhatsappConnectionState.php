<?php

namespace App\Enums;

enum WhatsappConnectionState: string
{
    case Connected = 'connected';
    case Disconnected = 'disconnected';
    case NeedsPairing = 'needs_pairing';

    public function label(): string
    {
        return match ($this) {
            self::Connected => 'Tersambung',
            self::Disconnected => 'Terputus',
            self::NeedsPairing => 'Perlu scan QR',
        };
    }
}
