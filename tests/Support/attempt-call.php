<?php

use App\Actions\Queue\CallNextAppointment;
use App\Actions\Queue\StartAppointmentService;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses anak test Concurrency Panggil paralel (PK-34, D-638).
 *
 *   start <id pendaftaran> <id petugas>      Panggil satu pasien; galat yang dihitung: kunci `status`
 *   call-next <id sesi> <id petugas>         Panggil berikutnya; galat yang dihitung: kunci `status`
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
    throw new RuntimeException('Call concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Call concurrency process connected to an unexpected database.');
}

Date::setTestNow(CarbonImmutable::parse(stream_get_contents(STDIN)));
$mode = $argv[1];
$actor = User::query()->findOrFail($argv[3]);

try {
    if ($mode === 'start') {
        $app->make(StartAppointmentService::class)->handle(Appointment::query()->findOrFail($argv[2]), $actor);
    } else {
        $app->make(CallNextAppointment::class)->handle(AppointmentSession::query()->findOrFail($argv[2]), $actor);
    }
    $accepted = true;
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    if (array_keys($errors) !== ['status']) {
        throw $exception;
    }
    $accepted = false;
}

echo json_encode(['database' => $database, 'accepted' => $accepted, 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
