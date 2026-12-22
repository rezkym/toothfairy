<?php

namespace App\Enums;

/** Jenis perubahan pendaftaran yang diberitahukan lewat WhatsApp (domains/09-notifications/data.md §1.2, D-841). */
enum AppointmentWhatsappType: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Rescheduled = 'rescheduled';
    case CancelledByStaff = 'cancelled_by_staff';
    case CancelledBySystem = 'cancelled_by_system';
    case CancelledWithSession = 'cancelled_with_session';
    case NoShow = 'no_show';
    case SessionDelayed = 'session_delayed';

    /**
     * Kelompok jenis yang saling menggantikan: jadwal mundur sendiri, dan tujuh jenis perubahan pendaftaran dalam satu kelompok (domains/12-whatsapp-service/spec.md §4.19).
     *
     * @return list<list<self>>
     */
    public static function replacementGroups(): array
    {
        return [
            [self::Approved, self::Rejected, self::Rescheduled, self::CancelledByStaff, self::CancelledBySystem, self::CancelledWithSession, self::NoShow],
            [self::SessionDelayed],
        ];
    }

    /** @return list<self> kelompok yang memuat jenis ini */
    public function replacementGroup(): array
    {
        [$changes, $delay] = self::replacementGroups();

        return $this === self::SessionDelayed ? $delay : $changes;
    }
}
