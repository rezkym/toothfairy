<?php

use App\Actions\Appointments\CreateWalkInAppointment;
use App\Models\AppointmentSession;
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
    throw new RuntimeException('Same NIK process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Same NIK process connected to an unexpected database.');
}

[, $now, $actorId, $sessionId, $nik, $ownMarker, $otherMarker] = $argv;
Date::setTestNow(CarbonImmutable::parse($now));

// Kedua proses saling menunggu tepat setelah pencarian pasien mirip, sehingga keduanya tidak melihat pasien yang dibuat proses lain.
DB::listen(function (QueryExecuted $query) use ($ownMarker, $otherMarker): void {
    if (! str_starts_with($query->sql, 'select * from `patients`') || is_file($ownMarker)) {
        return;
    }
    touch($ownMarker);
    $deadline = microtime(true) + 20;
    while (! is_file($otherMarker)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Same NIK process waited too long for the other process.');
        }
        usleep(5_000);
        clearstatcache();
    }
});

try {
    $app->make(CreateWalkInAppointment::class)->handle(
        User::query()->findOrFail((int) $actorId), AppointmentSession::query()->findOrFail((int) $sessionId), 'offline',
        ['name' => 'Pasien '.$actorId, 'phone' => '0812555500'.sprintf('%02d', (int) $actorId % 100), 'nik' => $nik],
    );
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
}

echo json_encode(['database' => $database, 'accepted' => $errors === [], 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
