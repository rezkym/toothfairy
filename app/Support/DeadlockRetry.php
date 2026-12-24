<?php

namespace App\Support;

/**
 * Banyak percobaan transaksi yang bisa saling menunggu dengan perubahan bank tindakan (domains/06-clinical-records/data.md §3,
 * D-1035); dipakai sebagai `attempts` pada `DB::transaction`. Tidak dibuat lebih besar karena Laravel juga mengulang saat
 * menunggu kunci terlalu lama (galat 1205), dan tiap percobaan bisa menunggu selama `innodb_lock_wait_timeout`.
 */
final class DeadlockRetry
{
    public const ATTEMPTS = 3;
}
