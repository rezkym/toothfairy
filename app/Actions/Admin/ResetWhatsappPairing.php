<?php

namespace App\Actions\Admin;

use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\User;

/**
 * Paksa pairing ulang satu sesi WhatsApp (D-202, D-885). Hasil dicatat di activitylog `whatsapp`, juga saat gagal (aksi sensitif:
 * memutus kanal pengiriman); properti hanya `session`, `result`, `device_unlinked`, `error_code` (tanpa QR/nomor/URL).
 */
class ResetWhatsappPairing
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
    public function handle(User $actor, string $session = WhatsappServiceClient::MAIN_SESSION): bool
    {
        try {
            $deviceUnlinked = $this->whatsappServiceClient->resetPairing($session);
        } catch (WhatsappServiceUnavailable $unavailable) {
            $this->audit->handle($actor, 'reset_whatsapp_pairing', $session, 'failed', null, $unavailable->errorCode);

            throw $unavailable;
        }

        $this->audit->handle($actor, 'reset_whatsapp_pairing', $session, 'success', $deviceUnlinked, null);

        return $deviceUnlinked;
    }
}
