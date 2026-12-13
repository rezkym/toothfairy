<?php

namespace App\Enums;

enum SystemSettingKey: string
{
    case DefaultSessionCapacity = 'default_session_capacity';
    case HelpContactPhone = 'help_contact_phone';
    case HelpContactHours = 'help_contact_hours';
}
