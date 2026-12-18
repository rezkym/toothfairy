<?php

namespace App\Actions\Whatsapp;

use App\Models\WhatsappDeliveryAttempt;
use App\Support\Audit\AuditRetention;

/**
 * Hapus catatan pengiriman WhatsApp (jenis otp dan notification) yang `created_at`-nya lebih tua dari masa simpannya
 * [D-827; domains/10-reports-audit/spec.md §4.4, domains/12-whatsapp-service/data.md]. Masa simpan dibaca dari kunci
 * `whatsapp-deliveries` pada `audit_retention` (bawaan 1 tahun, Selamanya = tidak menghapus apa pun). Catatan yang tepat di batas
 * umur dipertahankan. Hanya tabel `whatsapp_delivery_attempts`; catatan aktivitas dibersihkan oleh `activitylog:clean`.
 */
class CleanWhatsappDeliveryAttempts
{
    /** Jumlah catatan yang dihapus. */
    public function handle(): int
    {
        $years = AuditRetention::yearsIn(AuditRetention::stored(), AuditRetention::WHATSAPP_DELIVERIES);

        if ($years === null) {
            return 0;
        }

        return WhatsappDeliveryAttempt::query()->where('created_at', '<', now()->subDays(AuditRetention::days($years)))->delete();
    }
}
