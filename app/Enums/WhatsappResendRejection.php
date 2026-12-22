<?php

namespace App\Enums;

enum WhatsappResendRejection: string
{
    case NotFailed = 'not_failed';
    case Superseded = 'superseded';
    case AppointmentChanged = 'appointment_changed';
    case RecipientMissing = 'recipient_missing';
    case DelayChanged = 'delay_changed';
}
