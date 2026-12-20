<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Whatsapp\CheckWhatsappConnections;
use App\Integrations\WhatsappServiceUnavailable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Pemeriksaan terjadwal (12-whatsapp-service/backend.md §6, D-915, D-918). */
class CheckWhatsappConnectionsCommand extends Command
{
    protected $signature = 'app:check-whatsapp-connections';

    protected $description = 'Periksa sambungan WhatsApp tiap nomor dan kirim lonceng saat gangguan melewati ambang atau pulih.';

    public function handle(CheckWhatsappConnections $check): int
    {
        try {
            $check->handle();
        } catch (WhatsappServiceUnavailable $error) {
            Log::warning($error->errorCode);
            $this->error('Status sambungan WhatsApp tidak dapat dibaca.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
