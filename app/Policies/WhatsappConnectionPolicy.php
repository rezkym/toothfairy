<?php

namespace App\Policies;

use App\Models\User;

class WhatsappConnectionPolicy
{
    /** Status dan paksa pairing ulang WhatsApp: role Superadmin dan izin `whatsapp.manage` [D-439, D-577, D-578, D-583]. */
    public function manage(User $user): bool
    {
        return $user->hasRole('superadmin') && $user->can('whatsapp.manage');
    }
}
