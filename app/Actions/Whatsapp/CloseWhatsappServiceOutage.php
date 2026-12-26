<?php

namespace App\Actions\Whatsapp;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\WhatsappConnectionAlert;
use App\Notifications\WhatsappServiceRestored;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class CloseWhatsappServiceOutage
{
    public function handle(): void
    {
        DB::transaction(function (): void {
            $alert = WhatsappConnectionAlert::query()->lockForUpdate()
                ->where('session_key', WhatsappConnectionAlert::SERVICE_KEY)->first();

            if ($alert === null) {
                return;
            }

            $alert->delete();

            if ($alert->hasPassedThreshold()) {
                // Nomor yang masih terputus mendapat waktu untuk menyambung lagi setelah layanan pulih.
                WhatsappConnectionAlert::query()->where('session_key', '!=', WhatsappConnectionAlert::SERVICE_KEY)
                    ->whereNull('alerted_at')->delete();
            }

            if ($alert->alerted_at !== null) {
                $this->notifyRecovery($alert);
            }
        });
    }

    private function notifyRecovery(WhatsappConnectionAlert $alert): void
    {
        $recipients = User::query()->with(['roles.permissions', 'permissions', 'adminBranches'])
            ->whereKey($alert->recipient_ids)->where('account_status', AccountStatus::Active)->get()
            ->filter(fn (User $user): bool => $user->can('view-whatsapp'));

        Notification::send($recipients, new WhatsappServiceRestored);
    }
}
