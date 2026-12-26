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

    /**
     * Kode galat yang hanya ditulis aplikasi (layanan tidak pernah memakainya) bila hasil permintaan memasukkan pesan ke antrean belum diketahui;
     * pesan mungkin sudah tersimpan di layanan. Dipakai job pengirim (kapan mengulang) dan penerima laporan akhir (catatan job mana yang boleh
     * dikoreksi), domains/12-whatsapp-service/data.md §2 (D-948).
     *
     * @var list<string>
     */
    public const array UNCONFIRMED_OUTCOME_CODES = [self::CONNECTION_FAILED, self::UNEXPECTED_RESPONSE];

    private function __construct(
        public readonly string $errorCode,
        string $message,
        ?Throwable $previous = null,
        private readonly bool $rejectedByService = false,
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

    /** Layanan menjawab dan menolak permintaan (4xx selain 401): pesan pasti tidak tersimpan. Kodenya tetap `unexpected_response`. */
    public static function rejectedByService(): self
    {
        return new self(self::UNEXPECTED_RESPONSE, 'Layanan WhatsApp memberi jawaban yang tidak dikenal.', rejectedByService: true);
    }

    /** Benar bila layanan menjawab dan menolak permintaan antrean dengan 4xx selain 401: pesan pasti tidak tersimpan (D-976). */
    public function isDefiniteRejection(): bool
    {
        return $this->rejectedByService;
    }

    /** Benar bila pesan mungkin sudah tersimpan di layanan: waktu habis, atau jawaban yang tidak dikenal dan bukan penolakan pasti (D-948). */
    public function isOutcomeUnknown(): bool
    {
        return in_array($this->errorCode, self::UNCONFIRMED_OUTCOME_CODES, true) && ! $this->rejectedByService;
    }

    public function isServiceNotAnswering(): bool
    {
        return in_array($this->errorCode, [self::CONNECTION_FAILED, self::UNEXPECTED_RESPONSE], true);
    }
}
