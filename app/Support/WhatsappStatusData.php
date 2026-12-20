<?php

namespace App\Support;

use App\Enums\WhatsappDeliveryState;
use App\Models\WhatsappDeliveryAttempt;

class WhatsappStatusData
{
    private const int FAILURE_WINDOW_HOURS = 24;

    /**
     * Pengiriman gagal (`failed`, `connection_disconnected`, semua jenis pesan) per kunci pengirim dalam 24 jam terakhir (batas tepat
     * 24 jam ikut) [D-884]; satu query berkelompok. Pengirim tanpa catatan gagal tidak ada di hasil.
     *
     * @param  list<string>  $senders
     * @return array<string, int>
     */
    public function failuresBySender(array $senders): array
    {
        return WhatsappDeliveryAttempt::query()
            ->whereIn('sender', $senders)
            ->whereIn('delivery_state', [WhatsappDeliveryState::Failed, WhatsappDeliveryState::ConnectionDisconnected])
            ->where('created_at', '>=', now()->subHours(self::FAILURE_WINDOW_HOURS))
            ->selectRaw('sender, count(*) as failure_count')
            ->groupBy('sender')
            ->toBase()->pluck('failure_count', 'sender')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }
}
