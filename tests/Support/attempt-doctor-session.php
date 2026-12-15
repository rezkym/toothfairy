<?php

use App\Actions\Schedules\CreateManualSession;
use App\Actions\Schedules\SavePracticeSchedule;
use App\Actions\Schedules\UpdateSession;
use App\Models\AppointmentSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses anak test Concurrency bentrok sesi dokter (PK-22, PK-25, D-642, D-644). Galat yang dihitung: kunci `start_time`.
 *
 *   session  <id petugas> <atribut JSON>    sesi manual (`CreateManualSession`)
 *   reopen   <id petugas> <atribut JSON>    buka kembali sesi Dibatalkan `session_id` (`UpdateSession`)
 *   schedule <id petugas> <atribut JSON>    jadwal mingguan baru (`SavePracticeSchedule`)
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
    throw new RuntimeException('Doctor session concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Doctor session concurrency process connected to an unexpected database.');
}

Date::setTestNow(CarbonImmutable::parse(stream_get_contents(STDIN)));
[, $mode, $actorId, $json] = $argv;
$actor = User::query()->findOrFail($actorId);
$attributes = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

try {
    match ($mode) {
        'session' => $app->make(CreateManualSession::class)->handle($attributes, $actor),
        'reopen' => $app->make(UpdateSession::class)->handle(AppointmentSession::query()->findOrFail($attributes['session_id']), ['state' => 'open'], $actor),
        'schedule' => $app->make(SavePracticeSchedule::class)->handle(null, $attributes, $actor),
    };
    $accepted = true;
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    if (array_keys($errors) !== ['start_time']) {
        throw $exception;
    }
    $accepted = false;
}

echo json_encode(['database' => $database, 'accepted' => $accepted, 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
