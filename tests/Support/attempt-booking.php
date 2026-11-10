<?php

use App\Actions\Appointments\CreateOnlineAppointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
    throw new RuntimeException('Booking concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Booking concurrency process connected to an unexpected database.');
}

Date::setTestNow(CarbonImmutable::parse(stream_get_contents(STDIN)));
$session = AppointmentSession::query()->findOrFail($argv[1]);
$patient = Patient::query()->with('accountUser')->findOrFail($argv[2]);
$owner = $patient->accountUser;
if ($owner === null) {
    throw new RuntimeException('Booking concurrency process requires a patient account.');
}

try {
    $app->make(CreateOnlineAppointment::class)->handle($owner, $patient, $session);
    $accepted = true;
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    if (array_keys($errors) !== ['patient_id'] && array_keys($errors) !== ['appointment_session_id']) {
        throw $exception;
    }
    $accepted = false;
}

echo json_encode(['database' => $database, 'accepted' => $accepted, 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
