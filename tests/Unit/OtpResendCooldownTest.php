<?php

use App\Support\OtpResendCooldown;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

uses(TestCase::class);

/*
| Tahap jeda kirim ulang Kode OTP per nomor (AUTH-11, D-654, D-655; domains/01-auth-account/spec.md §3): 30, 60, lalu 120 detik
| menurut urutan permintaan yang diterima dalam jendela satu jam nomor itu; tahap terakhir berlaku untuk permintaan berikutnya.
*/

const OTP_COOLDOWN_TEST_PHONE = '6281234567890';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-13 10:00:00', 'UTC'));
});

it('AUTH-11, D-654: jeda setelah permintaan diterima ke-n adalah 30, 60, lalu 120 detik dan tahap terakhir berlaku seterusnya', function (int $accepted, int $seconds) {
    expect(OtpResendCooldown::secondsAfter($accepted))->toBe($seconds);
})->with([
    'ke-1' => [1, 30],
    'ke-2' => [2, 60],
    'ke-3' => [3, 120],
    'ke-5' => [5, 120],
    'ke-9' => [9, 120],
]);

it('D-654: tahap dibaca dari konfigurasi, bukan angka tertulis di kelas', function () {
    config(['clinic.otp_resend_seconds' => [7, 11]]);

    expect(OtpResendCooldown::secondsAfter(1))->toBe(7)
        ->and(OtpResendCooldown::secondsAfter(2))->toBe(11)
        ->and(OtpResendCooldown::secondsAfter(3))->toBe(11);
});

it('D-655: tanpa permintaan, hitungan diterima 0 dan sisa jeda 0', function () {
    expect(OtpResendCooldown::acceptedRequests(OTP_COOLDOWN_TEST_PHONE))->toBe(0)
        ->and(OtpResendCooldown::remainingSeconds(OTP_COOLDOWN_TEST_PHONE))->toBe(0);
});

it('D-655: hitungan diterima dan sisa jeda mengikuti kunci yang disimpan limiter otp-request', function () {
    // Bentuk kunci sama dengan yang disimpan middleware throttle: md5(<nama limiter><kunci>).
    RateLimiter::hit(md5('otp-request'.'otp-phone|'.OTP_COOLDOWN_TEST_PHONE), 3600);
    RateLimiter::hit(md5('otp-request'.'otp-resend|'.OTP_COOLDOWN_TEST_PHONE), 30);
    $this->travel(12)->seconds();

    expect(OtpResendCooldown::acceptedRequests(OTP_COOLDOWN_TEST_PHONE))->toBe(1)
        ->and(OtpResendCooldown::remainingSeconds(OTP_COOLDOWN_TEST_PHONE))->toBe(18);

    $this->travel(18)->seconds();

    expect(OtpResendCooldown::remainingSeconds(OTP_COOLDOWN_TEST_PHONE))->toBe(0)
        ->and(OtpResendCooldown::acceptedRequests(OTP_COOLDOWN_TEST_PHONE))->toBe(1);
});
