<?php

namespace App\Actions\Whatsapp;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\WhatsappConnectionAlert;
use App\Notifications\WhatsappServiceProblem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class RecordWhatsappServiceOutage
{
    public function handle(): void
    {
        DB::transaction(function (): void {
            $alert = WhatsappConnectionAlert::query()->lockForUpdate()
                ->where('session_key', WhatsappConnectionAlert::SERVICE_KEY)->first();

            if ($alert === null) {
                WhatsappConnectionAlert::create(['session_key' => WhatsappConnectionAlert::SERVICE_KEY, 'problem_since' => now()]);

                return;
            }

            if ($alert->alerted_at === null && $alert->hasPassedThreshold()) {
                $this->warn($alert);
            }
        });
    }

    private function warn(WhatsappConnectionAlert $alert): void
    {
        $recipients = User::query()->with(['roles.permissions', 'permissions', 'adminBranches'])
            ->role(['superadmin', 'admin'])->where('account_status', AccountStatus::Active)->get()
            ->filter(fn (User $user): bool => $user->can('view-whatsapp'));

        $alert->update(['alerted_at' => now(), 'recipient_ids' => $recipients->values()->modelKeys()]);
        Notification::send($recipients, new WhatsappServiceProblem($alert->problem_since));
    }
}
