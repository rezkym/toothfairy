<?php

namespace App\Enums;

enum WhatsappSendNowResult: string
{
    case Success = 'success';
    case Failed = 'failed';
    case NotWaiting = 'not_waiting';
    case NotFound = 'not_found';
}
