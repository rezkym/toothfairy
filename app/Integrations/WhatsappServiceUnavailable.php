<?php

namespace App\Integrations;

use RuntimeException;
use Throwable;

/**
 * Service WhatsApp tidak bisa dipakai: tidak dikonfigurasi, tidak terjangkau, menolak signature,
 * atau menjawab sesuatu yang tidak dikenal. Pesan sengaja tetap (tanpa data) [06 A6, D-198];
 * `errorCode` muat di whatsapp_delivery_attempts.error_code.
 */
final class WhatsappServiceUnavailable extends RuntimeException
{
    public const string NOT_CONFIGURED = 'not_configured';

    public const string CONNECTION_FAILED = 'connection_failed';

    public const string INVALID_SIGNATURE = 'invalid_signature';

    public const string UNEXPECTED_RESPONSE = 'unexpected_response';

    public const string RESET_FAILED = 'reset_failed';

    public const string QUEUE_UNAVAILABLE = 'queue_unavailable';

    public const string SESSION_NOT_FOUND = 'session_not_found';

    public const string DELETE_FAILED = 'delete_failed';

    public const string MESSAGE_NOT_FOUND = 'message_not_found';

    public const string MESSAGE_NOT_WAITING = 'message_not_waiting';

    private function __construct(
        public readonly string $errorCode,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function notConfigured(): self
    {
        return new self(self::NOT_CONFIGURED, 'Layanan WhatsApp belum dikonfigurasi.');
    }

    public static function connectionFailed(Throwable $previous): self
    {
        return new self(self::CONNECTION_FAILED, 'Layanan WhatsApp tidak dapat dihubungi.', $previous);
    }

    public static function invalidSignature(): self
    {
        return new self(self::INVALID_SIGNATURE, 'Layanan WhatsApp menolak tanda tangan permintaan.');
    }

    public static function resetFailed(): self
    {
        return new self(self::RESET_FAILED, 'Layanan WhatsApp gagal memulai pairing ulang.');
    }

    public static function sessionNotFound(): self
    {
        return new self(self::SESSION_NOT_FOUND, 'Sesi WhatsApp tidak ditemukan di layanan.');
    }

    public static function deleteFailed(): self
    {
        return new self(self::DELETE_FAILED, 'Layanan WhatsApp gagal menghapus sesi.');
    }

    public static function queueUnavailable(): self
    {
        return new self(self::QUEUE_UNAVAILABLE, 'Antrean layanan WhatsApp tidak tersedia.');
    }

    public static function messageNotFound(): self
    {
        return new self(self::MESSAGE_NOT_FOUND, 'Pesan tidak ada di antrean layanan WhatsApp.');
    }

    public static function messageNotWaiting(): self
    {
        return new self(self::MESSAGE_NOT_WAITING, 'Pesan sedang dikirim atau sudah selesai.');
    }

    public static function unexpectedResponse(): self
    {
        return new self(self::UNEXPECTED_RESPONSE, 'Layanan WhatsApp memberi jawaban yang tidak dikenal.');
    }
}
