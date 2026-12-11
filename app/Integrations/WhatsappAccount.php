<?php

namespace App\Integrations;

/**
 * Akun WhatsApp pengirim dari `/internal/health` (D-241 butir 2, MT-T11.2-01). `phone` = `62…` (domains/12-whatsapp-service/spec.md §6) atau null
 * bila tidak diketahui (akun LID); `name` = nama tampilan atau null.
 */
final readonly class WhatsappAccount
{
    public function __construct(public ?string $phone, public ?string $name) {}
}
