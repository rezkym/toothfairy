<?php

namespace App\Enums;

enum SystemSettingKey: string
{
    case AuditRetention = 'audit_retention';
    case HelpContactPhone = 'help_contact_phone';
    case HelpContactHours = 'help_contact_hours';
}
