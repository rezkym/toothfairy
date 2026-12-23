<?php

namespace App\Integrations;

use App\Enums\WhatsappDeliveryState;

/** Jawaban `GET /internal/messages/{request_id}` (domains/12-whatsapp-service/backend.md §1, D-801): status satu pesan di antrean layanan. */
final readonly class WhatsappMessageStatus
{
    public function __construct(public WhatsappDeliveryState $state, public int $attempt, public ?string $errorCode) {}
}
