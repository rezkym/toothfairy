<?php

namespace App\Integrations;

use App\Enums\WhatsappConnectionState;
use Carbon\CarbonImmutable;

/** Satu sesi pada jawaban `GET /internal/sessions` (D-241, D-800, D-882): status koneksi, akun pengirim, dan waktu terakhir tersambung (null bila tidak ada atau tidak valid). */
final readonly class WhatsappServiceStatus
{
    public function __construct(public WhatsappConnectionState $state, public ?WhatsappAccount $account, public ?CarbonImmutable $lastConnectedAt = null) {}
}
