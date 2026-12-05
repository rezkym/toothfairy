<?php

namespace App\Actions\Consents;

use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\User;

class AcceptConsent
{
    public function handle(User $user, ConsentText $consentText, ?string $ipAddress): Consent
    {
        return Consent::query()->firstOrCreate([
            'user_id' => $user->id,
            'consent_text_id' => $consentText->id,
        ], [
            'accepted_at' => now(),
            'ip_address' => $ipAddress,
        ]);
    }
}
