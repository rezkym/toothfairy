<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Proses anak test Concurrency penerima laporan `message.final` (PK-44.5; domains/12-whatsapp-service/tests.md).
 *
 *   post-whatsapp-event.php <isi laporan JSON> <berkas mulai>    Kunci bersama dibaca dari env WHATSAPP_SERVICE_SECRET
 *
 * Mencetak baris `ready`, menunggu sampai <berkas mulai> ada (sama untuk semua anak; kosong = langsung), lalu mengirim dan mencetak satu
 * baris JSON: `status` jawaban aplikasi. Laporan ditandatangani seperti layanan
 * (POST, jalur mentah, isi) lalu dilewatkan ke kernel HTTP yang sama dengan permintaan nyata.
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
    throw new RuntimeException('WhatsApp event concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('WhatsApp event concurrency process connected to an unexpected database.');
}

$path = '/internal/whatsapp/events';
$body = $argv[1];
$timestamp = (string) time();
$signature = hash_hmac('sha256', implode('.', [$timestamp, 'POST', $path, $body]), (string) config('services.whatsapp.secret'));

echo 'ready'.PHP_EOL;
fflush(STDOUT);

while ($argv[2] !== '' && ! is_file($argv[2])) {
    usleep(1000);
}

$kernel = $app->make(HttpKernel::class);
$response = $kernel->handle(Request::create($path, 'POST', [], [], [], [
    'CONTENT_TYPE' => 'application/json', 'HTTP_X_TIMESTAMP' => $timestamp, 'HTTP_X_SIGNATURE' => $signature,
], $body));

echo json_encode(['database' => $database, 'status' => $response->getStatusCode()], JSON_THROW_ON_ERROR).PHP_EOL;
