<?php

namespace App\Policies;

use App\Models\User;

class AuditLogPolicy
{
    /** Halaman audit log: izin `audit-log.view` dan salah satu role petugas, tanpa bypass role [D-439, D-581, D-584]. */
    public function view(User $user): bool
    {
        return $user->can('audit-log.view') && $user->hasAnyRole(['superadmin', 'admin', 'doctor', 'assistant']);
    }
}
