<?php

namespace App\Support;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappNotSentReason;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Database\Eloquent\Builder;

class WhatsappStatusData
{
    private const int FAILURE_WINDOW_HOURS = 24;

    /**
     * Pengiriman gagal (`failed`, `connection_disconnected`, semua jenis pesan) per kunci pengirim dalam 24 jam terakhir (batas tepat
     * 24 jam ikut) [D-884]; satu query berkelompok. Pengirim tanpa catatan gagal tidak ada di hasil. Pesan yang ditutup layanan karena aplikasi menjawab
     * "tidak boleh" (`error_code` salah satu `WhatsappNotSentReason`) bukan masalah nomor pengirim dan tidak dihitung [D-971]; baris tanpa `error_code` tetap dihitung.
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
            ->where(fn (Builder $closed) => $closed->whereNull('error_code')->orWhereNotIn('error_code', WhatsappNotSentReason::values()))
            ->selectRaw('sender, count(*) as failure_count')
            ->groupBy('sender')
            ->toBase()->pluck('failure_count', 'sender')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }
}
