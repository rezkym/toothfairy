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

    /** @return list<self> */
    public function replacementGroup(): array
    {
        return $this === self::SessionDelayed
            ? [self::SessionDelayed]
            : array_filter(self::cases(), static fn (self $type): bool => $type !== self::SessionDelayed);
    }
}
