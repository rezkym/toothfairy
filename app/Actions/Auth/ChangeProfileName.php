<?php

namespace App\Actions\Auth;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ChangeProfileName
{
    public function __construct(private readonly WriteAccountWithSelfPatients $writeAccountWithSelfPatients) {}

    /**
     * Menulis nama baru ke akun dan ke profil pasien `Self` miliknya dalam satu transaksi; tanpa audit dan tanpa
     * menyentuh pendaftaran (D-486, D-432, D-658). Nama yang sama tidak menulis baris apa pun, sehingga `updated_at`
     * tidak berubah.
     */
    public function handle(User $user, string $name): void
    {
        $this->writeAccountWithSelfPatients->handle($user, function (User $account, Collection $selfPatients) use ($name): void {
            $account->update(['name' => $name]);
            $selfPatients->each(fn (Patient $patient): bool => $patient->update(['name' => $name]));
        });
        // Yang ditulis akun terkunci, jadi model milik pemanggil dimuat ulang supaya tetap memuat nilai yang tersimpan.
        $user->refresh();
    }
}
