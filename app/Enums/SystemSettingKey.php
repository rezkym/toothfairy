<?php

namespace App\Enums;

enum SystemSettingKey: string
{
    case DefaultSessionCapacity = 'default_session_capacity';
    case AuditRetention = 'audit_retention';
}
