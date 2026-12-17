<?php

namespace App\Actions\Queue;

use App\Models\AppointmentSession;

/**
 * Jadwal mundur hilang sendiri saat pasien terakhir yang belum dilayani keluar dari antrean (D-707, D-708; domains/03-schedule-sessions/spec.md
 * §Jadwal mundur): kelima kolom penanda dikosongkan, tanpa baris riwayat dan tanpa kenaikan versi tambahan, sehingga pasien baru yang masuk
 * sesudahnya tidak menghidupkannya lagi. Pemanggil sudah memegang kunci sesi dan sudah mengubah status pendaftarannya.
 */
class EndServedSessionDelay
{
    public function handle(AppointmentSession $session): void
    {
        if ($session->delay_minutes === null || $session->appointments()->whereIn('status', AppointmentSession::UNSERVED_STATUSES)->exists()) {
            return;
        }

        $cleared = array_fill_keys(AppointmentSession::DELAY_COLUMNS, null);
        // Ditulis langsung agar atribut lain yang belum disimpan pemanggil (mis. sesi yang sedang dibatalkan) tetap disimpan oleh pemanggil.
        $session->newQuery()->whereKey($session->getKey())->update($cleared);
        $session->forceFill($cleared)->syncOriginalAttributes(AppointmentSession::DELAY_COLUMNS);
    }
}
