<?php

namespace App\Actions\Auth;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ChangePhone
{
    public function __construct(private readonly WriteAccountWithSelfPatients $writeAccountWithSelfPatients) {}

    public function handle(User $user, string $phone): void
    {
        $this->writeAccountWithSelfPatients->handle($user, function (User $account, Collection $selfPatients) use ($phone): void {
            $this->writePhone($account, $selfPatients, $phone);

            activity('auth')->causedBy($account)->withProperties([
                'user_id' => $account->id,
                'result' => 'success',
                'method' => 'settings_phone',
            ])->log('change_phone');
        });
        // Yang ditulis akun terkunci, jadi model milik pemanggil dimuat ulang supaya tetap memuat nilai yang tersimpan.
        $user->refresh();
    }

    /**
     * Menulis nomor baru ke akun dan pasien `Self` yang sudah dikunci `WriteAccountWithSelfPatients`, tanpa catatan aktivitas.
     * Dipanggil `handle()` dan `Admin\ChangeInactiveUserPhone` (D-237 butir 2).
     *
     * @param  Collection<int, Patient>  $lockedSelfPatients
     */
    public function writePhone(User $lockedAccount, Collection $lockedSelfPatients, string $phone): void
    {
        $lockedAccount->update(['phone' => $phone]);

        Patient::query()->whereKey($lockedSelfPatients->modelKeys())->update(['phone' => $phone]);
    }
}
