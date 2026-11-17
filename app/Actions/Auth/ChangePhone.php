<?php

namespace App\Actions\Auth;

use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChangePhone
{
    public function handle(User $user, string $phone): void
    {
        DB::transaction(function () use ($user, $phone): void {
            $this->applyPhone($user, $phone);

            activity('auth')->causedBy($user)->withProperties([
                'user_id' => $user->id,
                'result' => 'success',
                'method' => 'settings_phone',
            ])->log('change_phone');
        });
    }

    /**
     * Menulis nomor baru ke akun dan profil pasien `Self` miliknya (tanpa audit); pemanggil membuka transaksi.
     * Dipakai juga oleh `Admin\ChangeInactiveUserPhone` (D-237 butir 2).
     */
    public function applyPhone(User $user, string $phone): void
    {
        $user->update(['phone' => $phone]);

        Patient::query()->where('account_user_id', $user->id)
            ->where('relationship_to_account', FamilyRelationship::Self)
            ->update(['phone' => $phone]);
    }
}
