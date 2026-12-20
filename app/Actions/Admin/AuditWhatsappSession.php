<?php

namespace App\Actions\Admin;

use App\Models\User;

/**
 * Catatan audit satu aksi tulis atas sesi WhatsApp di kelompok `whatsapp` [D-885]: properti hanya `session`, `result`,
 * `device_unlinked`, `error_code` (tanpa QR, nomor, URL, secret) dan tanpa target model agar jejaknya tidak masuk lingkup cabang [OQ-123].
 */
class AuditWhatsappSession
{
    public function handle(User $actor, string $action, string $session, string $result, ?bool $deviceUnlinked, ?string $errorCode): void
    {
        activity('whatsapp')->causedBy($actor)->withProperties([
            'session' => $session,
            'result' => $result,
            'device_unlinked' => $deviceUnlinked,
            'error_code' => $errorCode,
        ])->log($action);
    }
}
