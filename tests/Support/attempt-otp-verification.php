<?php

use App\Actions\Otp\VerifyPasswordResetOtp;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses anak test Concurrency verifikasi Kode OTP (PK-17a; domains/12-whatsapp-service/spec.md §4.11 butir 9).
 *
 *   attempt-otp-verification.php <nomor ternormalisasi> <waktu ISO-8601>    Kode OTP dibaca dari stdin
 *
 * Mencetak baris `ready` tepat sebelum memanggil `VerifyPasswordResetOtp::handle` agar test induk tahu proses ini sudah siap
 * menunggu kunci baris, lalu satu baris JSON: `token` bila kode diterima, selain itu `errors` (hanya kunci `code` yang dihitung).
 */
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

// Proses anak tidak memuat phpunit.xml; jangan pernah menulis ke database development.
if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || DB::connection()->getDatabaseName() !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('OTP verification concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('OTP verification concurrency process connected to an unexpected database.');
}

Date::setTestNow(CarbonImmutable::parse($argv[2]));
$phone = $argv[1];
$code = trim(stream_get_contents(STDIN));

echo 'ready'.PHP_EOL;
fflush(STDOUT);

try {
    $token = $app->make(VerifyPasswordResetOtp::class)->handle($phone, $code);
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    if (array_keys($errors) !== ['code']) {
        throw $exception;
    }
    $token = null;
}

echo json_encode(['database' => $database, 'token' => $token, 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
