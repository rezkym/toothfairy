<?php

namespace App\Integrations;

use App\Enums\WhatsappConnectionState;

/** Jawaban `/internal/health` (D-198, D-241): status koneksi + akun pengirim (null bila tidak ada atau tidak valid). */
final readonly class WhatsappServiceStatus
{
    public function __construct(public WhatsappConnectionState $state, public ?WhatsappAccount $account) {}
}
