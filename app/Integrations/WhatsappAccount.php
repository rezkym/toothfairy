<?php

namespace App\Integrations;

/**
 * Akun WhatsApp pengirim satu sesi dari `GET /internal/sessions` (D-241 butir 2, D-800). `phone` = `62…` (domains/12-whatsapp-service/spec.md §6) atau null
 * bila tidak diketahui (akun LID); `name` = nama tampilan atau null.
 */
final readonly class WhatsappAccount
{
    public function __construct(public ?string $phone, public ?string $name) {}
}
