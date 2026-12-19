<?php

namespace App\Enums;

/**
 * Hasil kirim Kode OTP pemulihan password yang dilihat peminta (domains/01-auth-account/spec.md §6, D-805, D-809): sama bentuknya untuk
 * nomor terdaftar dan tidak, sehingga tidak membocorkan akun. Tanpa label: teks per keadaan ditulis di halaman Verifikasi kode.
 */
enum OtpDeliveryState: string
{
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
}
