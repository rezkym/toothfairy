<?php

namespace App\Integrations;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use Carbon\CarbonImmutable;

final readonly class WhatsappQueuedMessage
{
    public function __construct(
        public string $requestId,
        public WhatsappMessageKind $kind,
        public string $sender,
        public WhatsappDeliveryState $state,
        public int $attempt,
        public CarbonImmutable $scheduledAt,
    ) {}
}
