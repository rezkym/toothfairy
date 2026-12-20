<?php

namespace App\Actions\Admin;

use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\Branch;
use App\Models\User;

/**
 * "Hubungkan" nomor WhatsApp satu cabang [D-885, D-888]: meminta layanan membuat sesi cabang itu. Ditolak bila cabang sudah punya
 * sesi, supaya halaman basi tidak memutus sesi yang baru tersambung; penolakan bukan aksi tulis dan tidak diaudit.
 */
class ConnectWhatsappBranch
{
    public function __construct(
        private readonly WhatsappServiceClient $whatsappServiceClient,
        private readonly AuditWhatsappSession $audit,
    ) {}

    /**
     * @return bool true = sesi dibuat; false = cabang sudah punya sesi (tidak ada yang diubah)
     *
     * @throws WhatsappServiceUnavailable bila daftar sesi gagal dibaca (tanpa audit) atau pembuatan gagal (setelah audit `failed`)
     */
    public function handle(User $actor, Branch $branch): bool
    {
        $session = $this->whatsappServiceClient->branchSession($branch->id);

        if (array_key_exists($session, $this->whatsappServiceClient->sessions())) {
            return false;
        }

        try {
            $deviceUnlinked = $this->whatsappServiceClient->resetPairing($session);
        } catch (WhatsappServiceUnavailable $unavailable) {
            $this->audit->handle($actor, 'connect_whatsapp_session', $session, 'failed', null, $unavailable->errorCode);

            throw $unavailable;
        }

        $this->audit->handle($actor, 'connect_whatsapp_session', $session, 'success', $deviceUnlinked, null);

        return true;
    }
}
