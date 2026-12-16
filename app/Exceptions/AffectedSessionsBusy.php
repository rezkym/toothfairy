<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Sesi yang terkena perubahan jadwal atau jam buka sedang dipakai atau baru diubah petugas lain. Membatalkan transaksi, lalu diulang
 * `App\Support\AffectedSessionsRetry`; tidak pernah sampai ke pengguna.
 */
class AffectedSessionsBusy extends RuntimeException {}
