<?php

namespace App\Actions\Admin;

use App\Models\User;

class AuditWhatsappMessage
{
    public function handle(User $actor, string $action, ?string $session, string $result, ?string $errorCode): void
    {
        activity('whatsapp')->causedBy($actor)->withProperties([
            'session' => $session, 'result' => $result, 'error_code' => $errorCode,
        ])->log($action);
    }
}
