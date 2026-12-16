<?php

namespace App\Actions\Appointments;

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;

/**
 * Kunci bersama dokter, lalu cabang, milik sesi yang akan dikunci pemanggil (D-691, D-680; domains/04-booking/data.md §3). Jalur yang
 * menulis catatan aktivitas `appointments` di bawah kunci sesi meminta kunci bersama baris dokter dan cabang lewat FK catatan itu;
 * simpan sesi dan Panggil memegang dokter lebih dulu, jadi urutannya harus sama: dokter → cabang → sesi → pasien.
 */
class LockSessionPractices
{
    /**
     * Dibaca sebelum transaksi (bacaan biasa di luar transaksi tidak membuka snapshot REPEATABLE READ). Dokter dan cabang sebuah
     * sesi tidak pernah berubah sesudah sesi dibuat, jadi hasil bacaan ini tetap sah di dalam transaksi.
     *
     * @param  list<int>  $sessionIds
     * @return array{doctor_ids: list<int>, branch_ids: list<int>} urut id menaik, tanpa duplikat
     */
    public function read(array $sessionIds): array
    {
        $sessions = AppointmentSession::query()->whereKey($sessionIds)->get(['doctor_id', 'branch_id']);

        return [
            'doctor_ids' => array_values($sessions->map(fn (AppointmentSession $session): int => $session->doctor_id)->unique()->sort()->all()),
            'branch_ids' => array_values($sessions->map(fn (AppointmentSession $session): int => $session->branch_id)->unique()->sort()->all()),
        ];
    }

    /**
     * Wajib query pertama di transaksi, sebelum bacaan biasa mana pun (Gate dan eager load termasuk).
     *
     * @param  array{doctor_ids: list<int>, branch_ids: list<int>}  $practices  hasil `read()`
     */
    public function lock(array $practices): void
    {
        Doctor::query()->whereKey($practices['doctor_ids'])->orderBy('id')->sharedLock()->pluck('id');
        Branch::query()->whereKey($practices['branch_ids'])->orderBy('id')->sharedLock()->pluck('id');
    }
}
