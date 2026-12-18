<?php

namespace App\Console\Commands;

use App\Actions\Whatsapp\CleanWhatsappDeliveryAttempts;
use Illuminate\Console\Command;

class CleanWhatsappDeliveryAttemptsCommand extends Command
{
    protected $signature = 'app:clean-whatsapp-delivery-attempts';

    protected $description = 'Hapus catatan pengiriman WhatsApp yang melewati masa simpannya.';

    public function handle(CleanWhatsappDeliveryAttempts $cleanWhatsappDeliveryAttempts): int
    {
        $deletedCount = $cleanWhatsappDeliveryAttempts->handle();

        $this->info("Catatan pengiriman WhatsApp yang dihapus: {$deletedCount}.");

        return self::SUCCESS;
    }
}
