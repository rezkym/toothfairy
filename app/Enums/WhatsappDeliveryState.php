<?php

namespace App\Enums;

enum WhatsappDeliveryState: string
{
    case Queued = 'queued';
    case Attempted = 'attempted';
    case AcceptedByClient = 'accepted_by_client';
    case Failed = 'failed';
    case ConnectionDisconnected = 'connection_disconnected';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Dalam antrean',
            self::Attempted => 'Sedang dikirim',
            self::AcceptedByClient => 'Diterima layanan WhatsApp',
            self::Failed => 'Gagal',
            self::ConnectionDisconnected => 'WhatsApp terputus',
        };
    }
}
