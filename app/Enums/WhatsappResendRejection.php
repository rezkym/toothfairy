<?php

namespace App\Enums;

enum WhatsappResendRejection: string
{
    case NotFailed = 'not_failed';
    case Superseded = 'superseded';
    case AppointmentChanged = 'appointment_changed';
    case RecipientMissing = 'recipient_missing';
    case DelayChanged = 'delay_changed';
    case SessionPassed = 'session_passed';

    /** Penolakan Kirim ulang untuk alasan yang dihasilkan aturan "masih berlaku"; `recipient_changed` dan `message_unknown` tidak pernah sampai ke Kirim ulang. */
    public static function fromReason(WhatsappNotSentReason $reason): self
    {
        return self::from($reason->value);
    }
}
