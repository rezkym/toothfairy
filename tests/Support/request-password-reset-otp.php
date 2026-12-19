<?php

use App\Actions\Otp\RequestPasswordResetOtp;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Proses anak test Concurrency permintaan Kode OTP (PK-44.6; domains/12-whatsapp-service/spec.md §4.11 butir 8, D-803).
 *
 *   request-password-reset-otp.php <nomor ternormalisasi> <waktu ISO-8601>
 *
 * Layanan WhatsApp dipalsukan di dalam proses ini (nomor utama tersambung, antrean menerima pesan). Mencetak baris `ready` tepat
 * sebelum memanggil `RequestPasswordResetOtp::handle` agar test induk tahu proses ini sudah siap menunggu kunci baris, lalu satu baris
 * JSON: hasil kiriman dan `request_id` setiap pesan yang masuk antrean.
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
    throw new RuntimeException('OTP request concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('OTP request concurrency process connected to an unexpected database.');
}

Date::setTestNow(CarbonImmutable::parse($argv[2]));
$phone = $argv[1];
$serviceUrl = 'http://whatsapp.test:3001';
config(['services.whatsapp.url' => $serviceUrl, 'services.whatsapp.secret' => 'rahasia-uji-otp-serentak']);
Queue::fake();
Http::preventStrayRequests();
Http::fake([
    $serviceUrl.'/internal/sessions' => Http::response(['sessions' => [['key' => 'main', 'connection' => 'connected']]]),
    $serviceUrl.'/internal/messages' => fn (Request $request) => Http::response(
        ['request_id' => $request->data()['request_id'], 'state' => 'queued', 'scheduled_at' => '2026-12-18T10:00:00.000Z'],
        202,
    ),
    $serviceUrl.'/internal/messages/*' => Http::response(['error_code' => 'message_not_found'], 404),
]);

echo 'ready'.PHP_EOL;
fflush(STDOUT);

$delivery = $app->make(RequestPasswordResetOtp::class)->handle($phone, (string) Str::uuid());
$enqueued = Http::recorded(fn (Request $request): bool => $request->method() === 'POST')
    ->map(fn (array $pair): string => $pair[0]->data()['request_id'])
    ->values()
    ->all();

echo json_encode([
    'database' => $database,
    'delivery' => $delivery instanceof BackedEnum ? $delivery->value : $delivery,
    'enqueued' => $enqueued,
], JSON_THROW_ON_ERROR).PHP_EOL;
