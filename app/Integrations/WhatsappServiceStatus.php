<?php

namespace App\Integrations;

use App\Enums\WhatsappConnectionState;

/** Satu sesi pada jawaban `GET /internal/sessions` (D-241, D-800): status koneksi + akun pengirim (null bila tidak ada atau tidak valid). */
final readonly class WhatsappServiceStatus
{
    public function __construct(public WhatsappConnectionState $state, public ?WhatsappAccount $account) {}
}
