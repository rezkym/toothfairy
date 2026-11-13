<?php

namespace App\Actions\Admin;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class EnsureActiveSuperadminRemains
{
    /**
     * Menolak perubahan bila `$target` adalah Superadmin aktif terakhir; akun lain dihitung hanya bila role superadmin dan aktif [D-213].
     *
     * @throws ValidationException
     */
    public function handle(User $target, string $errorKey): void
    {
        $anotherActiveSuperadmin = User::query()->role('superadmin')
            ->where('account_status', AccountStatus::Active)->whereKeyNot($target->id)
            ->lockForUpdate()->exists();

        if (! $anotherActiveSuperadmin) {
            throw ValidationException::withMessages([$errorKey => trans('users.last_superadmin')]);
        }
    }
}
