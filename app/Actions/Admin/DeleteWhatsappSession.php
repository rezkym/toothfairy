<?php

namespace App\Actions\Admin;

use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\User;

/**
 * Hapus satu sesi WhatsApp di layanan [D-885]. Hasil dicatat di activitylog `whatsapp`, juga saat gagal; properti hanya `session`,
 * `result`, `device_unlinked`, `error_code` (tanpa QR/nomor/URL).
 */
class DeleteWhatsappSession
{
    public function __construct(
        private readonly WhatsappServiceClient $whatsappServiceClient,
        private readonly AuditWhatsappSession $audit,
    ) {}

    /**
     * @return bool `device_unlinked` dari service
     *
     * @throws WhatsappServiceUnavailable setelah audit `failed` ditulis
     */
    public function handle(User $actor, string $session): bool
    {
        try {
            $deviceUnlinked = $this->whatsappServiceClient->deleteSession($session);
        } catch (WhatsappServiceUnavailable $unavailable) {
            $this->audit->handle($actor, 'delete_whatsapp_session', $session, 'failed', null, $unavailable->errorCode);

            throw $unavailable;
        }

        $this->audit->handle($actor, 'delete_whatsapp_session', $session, 'success', $deviceUnlinked, null);

        return $deviceUnlinked;
    }
}
