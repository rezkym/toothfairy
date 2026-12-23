<?php

use App\Actions\Appointments\CreateOnlineAppointment;
use App\Actions\Queue\StartAppointmentService;
use App\Actions\Schedules\UpdateSession;
use App\Models\Appointment;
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
 * Proses anak test Concurrency pembatalan sesi (PK-27, D-645).
 *
 *   cancel <id sesi> <id petugas>            batalkan sesi; galat yang dihitung: kunci `state`
 *   call <id pendaftaran> <id petugas>       Panggil pasien; galat yang dihitung: kunci `status`
 *   book <id sesi> <id pasien>               daftar daring; galat yang dihitung: kunci `appointment_session_id`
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
    throw new RuntimeException('Session cancellation concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Session cancellation concurrency process connected to an unexpected database.');
}

Date::setTestNow(CarbonImmutable::parse(stream_get_contents(STDIN)));
[, $mode, $targetId, $personId] = $argv;

try {
    match ($mode) {
        'cancel' => $app->make(UpdateSession::class)->handle(AppointmentSession::query()->findOrFail($targetId), ['state' => 'cancelled'], User::query()->findOrFail($personId), fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null)),
        'call' => $app->make(StartAppointmentService::class)->handle(Appointment::query()->findOrFail($targetId), User::query()->findOrFail($personId)),
        'book' => $app->make(CreateOnlineAppointment::class)->handle(
            Patient::query()->findOrFail($personId)->accountUser()->sole(), Patient::query()->findOrFail($personId), AppointmentSession::query()->findOrFail($targetId),
        ),
    };
    $accepted = true;
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    if (array_keys($errors) !== [['cancel' => 'state', 'call' => 'status', 'book' => 'appointment_session_id'][$mode]]) {
        throw $exception;
    }
    $accepted = false;
}

echo json_encode(['database' => $database, 'accepted' => $accepted, 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
