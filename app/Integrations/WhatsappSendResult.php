<?php

namespace App\Integrations;

use App\Enums\WhatsappDeliveryState;

/**
 * Jawaban service WhatsApp atas satu permintaan kirim OTP (03-system-design.md §8, D-198).
 * Hanya data: aturan retry diputuskan Job SendPasswordResetOtp. `retryable` benar hanya untuk
 * kegagalan yang §8 sebut sementara (disconnected, send_failed, send_timeout).
 */
final readonly class WhatsappSendResult
{
    public function __construct(
        public WhatsappDeliveryState $state,
        public ?string $errorCode,
        public bool $retryable,
    ) {}
}
