<?php

namespace App\Enums;

enum WhatsappMessageKind: string
{
    case Otp = 'otp';
    case Notification = 'notification';
}
