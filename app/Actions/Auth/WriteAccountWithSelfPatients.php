<?php

namespace App\Actions\Auth;

use App\Enums\FamilyRelationship;
use App\Exceptions\SelfPatientLinkedMeanwhile;
use App\Models\Patient;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Transaksi untuk tulisan yang menyentuh akun dan pasien diri sendiri miliknya (D-68, D-237, D-486). Urutan kuncinya pasien lalu
 * akun, sama dengan pendaftaran online serta pindah dan tautkan akun.
 */
class WriteAccountWithSelfPatients
{
    /**
     * `$write` menerima akun dan pasien diri sendiri yang sudah terkunci.
     *
     * Tidak boleh dipanggil di dalam transaksi lain: transaksi luar dapat sudah membentuk snapshot sehingga pasien yang baru
     * ditautkan tidak terlihat, dan rollback percobaan pertama ke savepoint tidak melepas kunci akun, sehingga pengulangan
     * mengunci pasien sesudah akun.
     *
     * @param  Closure(User, Collection<int, Patient>): mixed  $write
     *
     * @throws SelfPatientLinkedMeanwhile
     */
    public function handle(User $user, Closure $write): mixed
    {
        try {
            return $this->attempt($user, $write);
        } catch (SelfPatientLinkedMeanwhile) {
            return $this->attempt($user, $write);
        }
    }

    /** @param  Closure(User, Collection<int, Patient>): mixed  $write */
    private function attempt(User $user, Closure $write): mixed
    {
        $patientIds = $this->selfPatientIds($user);

        return DB::transaction(function () use ($user, $write, $patientIds): mixed {
            // Dikunci lewat id utama: kunci lewat `account_user_id` ikut mengunci celah indeks, sehingga petugas yang menambah anggota
            // keluarga sambil memegang akun ini saling menunggu dengan simpanan ini.
            $patients = Patient::query()->whereKey($patientIds)->orderBy('id')->lockForUpdate()->get();
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            // Harus menjadi bacaan biasa pertama transaksi ini, supaya snapshot-nya terbentuk sesudah kedua kunci.
            $currentIds = $this->selfPatientIds($user);
            if (array_diff($currentIds, $patientIds) !== []) {
                throw new SelfPatientLinkedMeanwhile("Akun {$account->id}: pasien diri sendiri ditautkan sebelum akun terkunci.");
            }

            return $write($account, $patients->whereIn('id', $currentIds));
        });
    }

    /** @return array<int, mixed> */
    private function selfPatientIds(User $user): array
    {
        return Patient::query()->where('account_user_id', $user->id)
            ->where('relationship_to_account', FamilyRelationship::Self)->pluck('id')->all();
    }
}
