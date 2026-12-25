<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Pasien diri sendiri ditautkan ke akun sesudah daftarnya dibaca dan sebelum akun terkunci. Membatalkan transaksi, lalu diulang satu
 * kali oleh `App\Actions\Auth\WriteAccountWithSelfPatients`; bila terjadi lagi, galatnya diteruskan ke pemanggil.
 */
class SelfPatientLinkedMeanwhile extends RuntimeException {}
