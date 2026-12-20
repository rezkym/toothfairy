<?php

use App\Actions\Appointments\CreateOnlineAppointment;
use App\Actions\Schedules\UpdateSession;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses anak test Concurrency jam beririsan per pasien (PK-31, D-631).
 *
 *   book <id sesi> <id pasien>                              pasien daring mendaftar ke sesi; galat yang dihitung: kunci `patient_id`
 *   shift <id sesi> <id petugas> <Y-m-d> <HH:mm> <HH:mm>    petugas menggeser jam sesi; galat yang dihitung: kunci `start_time`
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
    throw new RuntimeException('Overlap concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Overlap concurrency process connected to an unexpected database.');
}

Date::setTestNow(CarbonImmutable::parse(stream_get_contents(STDIN)));
$mode = $argv[1];
$session = AppointmentSession::query()->findOrFail($argv[2]);
$expectedKey = $mode === 'book' ? 'patient_id' : 'start_time';

try {
    if ($mode === 'book') {
        $patient = Patient::query()->with('accountUser')->findOrFail($argv[3]);
        $owner = $patient->accountUser ?? throw new RuntimeException('Overlap concurrency process requires a patient account.');
        $app->make(CreateOnlineAppointment::class)->handle($owner, $patient, $session);
    } else {
        $staff = User::query()->findOrFail($argv[3]);
        $app->make(UpdateSession::class)->handle($session, ['date' => $argv[4], 'start_time' => $argv[5], 'end_time' => $argv[6]], $staff, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));
    }
    $accepted = true;
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    if (array_keys($errors) !== [$expectedKey]) {
        throw $exception;
    }
    $accepted = false;
}

echo json_encode(['database' => $database, 'accepted' => $accepted, 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
