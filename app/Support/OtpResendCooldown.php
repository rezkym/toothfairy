<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Jeda kirim ulang Kode OTP bertahap per nomor (AUTH-11, D-654, D-655): tahapnya menurut jumlah permintaan yang diterima
 * dalam jendela satu jam nomor itu. Satu-satunya pemilik nama limiter, bentuk kunci, dan aturan tahap; dipakai limiter
 * `otp-request` dan halaman Verifikasi kode.
 */
final class OtpResendCooldown
{
    public const LIMITER = 'otp-request';

    /** Kunci jendela satu jam per nomor; jumlah isinya = permintaan yang diterima. */
    public static function hourKey(string $phone): string
    {
        return 'otp-phone|'.$phone;
    }

    public static function cooldownKey(string $phone): string
    {
        return 'otp-resend|'.$phone;
    }

    /** Jeda (detik) sesudah permintaan diterima ke-$acceptedRequests; tahap terakhir berlaku untuk yang berikutnya. */
    public static function secondsAfter(int $acceptedRequests): int
    {
        $stages = array_values(config()->array('clinic.otp_resend_seconds'));

        return $stages[min($acceptedRequests, count($stages)) - 1];
    }

    /** Permintaan yang sudah diterima dalam jendela satu jam nomor ini. */
    public static function acceptedRequests(string $phone): int
    {
        return RateLimiter::attempts(self::storedKey(self::hourKey($phone)));
    }

    /** Sisa detik jeda nomor ini; 0 bila tidak sedang jeda. */
    public static function remainingSeconds(string $phone): int
    {
        $key = self::storedKey(self::cooldownKey($phone));

        return RateLimiter::tooManyAttempts($key, 1) ? RateLimiter::availableIn($key) : 0;
    }

    /** Kunci yang disimpan middleware throttle: lihat ThrottleRequests::handleRequestUsingNamedLimiter. */
    private static function storedKey(string $limitKey): string
    {
        return md5(self::LIMITER.$limitKey);
    }
}
