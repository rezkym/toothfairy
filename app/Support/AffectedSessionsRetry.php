<?php

namespace App\Support;

use App\Exceptions\AffectedSessionsBusy;
use Closure;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pengulang simpanan yang mengubah sesi terkena (domains/03-schedule-sessions/data.md §3). Hanya dipakai pemanggil terluar:
 * pengulangan di dalam transaksi lain hanya kembali ke savepoint, sehingga kunci dan snapshot lama tetap dipakai.
 */
class AffectedSessionsRetry
{
    private const int MAX_ATTEMPTS = 5;

    /** Jeda di luar transaksi agar pemegang sesi sempat selesai; NOWAIT sendiri gagal seketika. */
    private const int DELAY_MILLISECONDS = 200;

    /**
     * @template TResult
     *
     * @param  string  $errorKey  isian layar tempat pesan "sedang dipakai petugas lain" tampil bila percobaan habis
     * @param  Closure(): TResult  $save  membuka transaksinya sendiri dan membaca semuanya dari awal
     * @return TResult
     *
     * @throws ValidationException
     */
    public function handle(string $errorKey, Closure $save): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $save();
            } catch (AffectedSessionsBusy) {
                if ($attempt === self::MAX_ATTEMPTS) {
                    throw ValidationException::withMessages([$errorKey => trans('schedules.sessions_busy')]);
                }
                Sleep::for(self::DELAY_MILLISECONDS)->milliseconds();
            }
        }
    }
}
