<?php

namespace App\Support;

/**
 * Tanda tangan HMAC rute service dan laporan `message.final` (domains/12-whatsapp-service/backend.md §1): heksadesimal
 * HMAC-SHA256(kunci, waktu + "." + METODE + "." + jalur + "." + isi). Jalur = jalur mentah persis seperti dikirim, termasuk query.
 */
class WhatsappSignature
{
    public static function compute(string $secret, string $timestamp, string $method, string $path, string $body): string
    {
        return hash_hmac('sha256', implode('.', [$timestamp, strtoupper($method), $path, $body]), $secret);
    }
}
