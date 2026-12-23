<?php

namespace App\Enums;

/**
 * Alasan aplikasi menjawab "tidak boleh" pada pemeriksaan sebelum kirim; layanan menyimpannya sebagai `error_code` catatan gagal pesan yang ditutup
 * (domains/12-whatsapp-service/spec.md §4.20, D-965). Nilainya sama persis dengan larik `reject` di whatsapp-service/test/fixtures/message-check-contract.json.
 */
enum WhatsappNotSentReason: string
{
    case Superseded = 'superseded';
    case AppointmentChanged = 'appointment_changed';
    case SessionPassed = 'session_passed';
    case DelayChanged = 'delay_changed';
    case RecipientMissing = 'recipient_missing';
    case RecipientChanged = 'recipient_changed';
    case MessageUnknown = 'message_unknown';

    /** Nomor tujuan yang kosong atau berganti membuat pasien tidak menerima kabar tanpa petugas tahu: lonceng tetap berbunyi (D-968). */
    public function ringsBellAlways(): bool
    {
        return in_array($this, [self::RecipientMissing, self::RecipientChanged], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $reason): string => $reason->value, self::cases());
    }
}
