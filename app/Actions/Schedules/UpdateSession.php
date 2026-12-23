<?php

namespace App\Actions\Schedules;

use App\Models\AppointmentSession;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Closure;

class UpdateSession
{
    public function __construct(private readonly SaveSession $saveSession) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  Closure(int): WhatsappSendChoice|null  $whatsappFor  pilihan pop-up per id pendaftaran terdampak; null = petugas tidak memilih (D-856)
     */
    public function handle(AppointmentSession $session, array $attributes, User $actor, ?Closure $whatsappFor = null): AppointmentSession
    {
        return $this->saveSession->handle($session, $attributes, $actor, $whatsappFor);
    }
}
