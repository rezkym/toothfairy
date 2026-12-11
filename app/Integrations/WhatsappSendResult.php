<?php

namespace App\Integrations;

use App\Enums\WhatsappDeliveryState;

/**
 * Jawaban service WhatsApp atas satu permintaan kirim OTP (domains/12-whatsapp-service/backend.md §3, D-198).
 * Hanya data: aturan retry diputuskan Job SendPasswordResetOtp. `retryable` benar hanya untuk
 * kegagalan yang domains/12-whatsapp-service/backend.md §7 sebut sementara (disconnected, send_failed, send_timeout).
 */
final readonly class WhatsappSendResult
{
    public function __construct(
        public WhatsappDeliveryState $state,
        public ?string $errorCode,
        public bool $retryable,
    ) {}
}
