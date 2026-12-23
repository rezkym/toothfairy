<?php

use App\Actions\Admin\CreateTreatment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Exception pada skrip mandiri harus membuat proses gagal, agar test induk menerima sebabnya.
set_exception_handler(function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

// phpunit.xml tidak dimuat proses anak; tolak konfigurasi selain database test sebelum menulis.
if (! $app->environment('testing') || config('database.default') !== 'mysql' || DB::connection()->getDatabaseName() !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Treatment name process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Treatment name process connected to an unexpected database.');
}

[, $now, $actorId, $branchId, $name, $ownMarker, $otherMarker] = $argv;
Date::setTestNow(CarbonImmutable::parse($now));

/*
| Berhenti tepat setelah pencarian bentrok (kueri pertama ke `treatments`) lalu menunggu proses lain paling lama dua detik.
| Tanpa penguncian keduanya bertemu di titik ini; dengan kunci klinik proses kedua tertahan sebelum titik ini sehingga
| proses pertama lanjut setelah batas waktu.
*/
DB::listen(function (QueryExecuted $query) use ($ownMarker, $otherMarker): void {
    if (! str_contains($query->sql, 'from `treatments`') || is_file($ownMarker)) {
        return;
    }
    touch($ownMarker);
    $deadline = microtime(true) + 2;
    while (! is_file($otherMarker) && microtime(true) < $deadline) {
        usleep(5_000);
        clearstatcache();
    }
});

try {
    $app->make(CreateTreatment::class)->handle(
        ['name' => $name, ...($branchId === '' ? [] : ['branch_id' => (int) $branchId])],
        User::query()->findOrFail((int) $actorId),
    );
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
}

echo json_encode(['database' => $database, 'accepted' => $errors === [], 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
