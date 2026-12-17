<?php

namespace App\Actions\Auth;

use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChangeProfileName
{
    /**
     * Menulis nama baru ke akun dan ke profil pasien `Self` miliknya dalam satu transaksi; tanpa audit dan tanpa
     * menyentuh pendaftaran (D-486, D-432, D-658). Nama yang sama tidak menulis baris apa pun, sehingga `updated_at`
     * tidak berubah.
     */
    public function handle(User $user, string $name): void
    {
        DB::transaction(function () use ($user, $name): void {
            $user->update(['name' => $name]);

            Patient::query()->where('account_user_id', $user->id)
                ->where('relationship_to_account', FamilyRelationship::Self)
                ->get()
                ->each(fn (Patient $patient): bool => $patient->update(['name' => $name]));
        });
    }
}
