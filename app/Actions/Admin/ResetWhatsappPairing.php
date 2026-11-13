<?php

namespace App\Actions\Admin;

use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\User;

/**
 * Paksa pairing ulang WhatsApp klinik oleh Superadmin (D-202). Hasil dicatat di activitylog `whatsapp`, juga saat gagal
 * (aksi sensitif: memutus kanal OTP); properti hanya `result`, `device_unlinked`, `error_code` (tanpa QR/nomor/URL).
 */
class ResetWhatsappPairing
{
    public function __construct(private readonly WhatsappServiceClient $whatsappServiceClient) {}

    /**
     * @return bool `device_unlinked` dari service
     *
     * @throws WhatsappServiceUnavailable setelah audit `failed` ditulis
     */
    public function handle(User $actor): bool
    {
        try {
            $deviceUnlinked = $this->whatsappServiceClient->resetPairing();
        } catch (WhatsappServiceUnavailable $unavailable) {
            $this->audit($actor, 'failed', null, $unavailable->errorCode);

            throw $unavailable;
        }

        $this->audit($actor, 'success', $deviceUnlinked, null);

        return $deviceUnlinked;
    }

    private function audit(User $actor, string $result, ?bool $deviceUnlinked, ?string $errorCode): void
    {
        activity('whatsapp')->causedBy($actor)->withProperties([
            'result' => $result,
            'device_unlinked' => $deviceUnlinked,
            'error_code' => $errorCode,
        ])->log('reset_whatsapp_pairing');
    }
}
