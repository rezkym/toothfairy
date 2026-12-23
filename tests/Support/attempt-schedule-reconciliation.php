<?php

use App\Actions\Admin\UpdateBranchOpeningHours;
use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateStaffAppointment;
use App\Actions\Queue\StartAppointmentService;
use App\Actions\Schedules\CreateManualSession;
use App\Actions\Schedules\SavePracticeSchedule;
use App\Actions\Schedules\SaveSession;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses anak test Concurrency perubahan jadwal dan jam buka terhadap sesi (PK-26, domains/03-schedule-sessions/data.md §3).
 *
 *   schedule <id petugas> <JSON {id, ...perubahan}>      ubah jadwal mingguan; galat yang dihitung: `start_time`
 *   hours    <id petugas> <JSON {branch_id, days}>       simpan jam buka mingguan; galat yang dihitung: `days`
 *   session  <id petugas> <JSON atribut sesi>            sesi manual baru; galat yang dihitung: `start_time`
 *   shift    <id petugas> <JSON {id, ...atribut}>        geser sesi yang ada; galat yang dihitung: `start_time`
 *   book     <id petugas> <JSON {patient_id, session_id}> daftar oleh petugas; galat yang dihitung: `appointment_session_id`
 *   cancel   <id petugas> <JSON {appointment_id}>        batalkan pendaftaran
 *   call     <id petugas> <JSON {appointment_id}>        Panggil pasien; galat yang dihitung: `status`
 *
 * Argumen ke-4 (JSON) mengatur urutan tetap antarproses dengan berkas penanda:
 *   wait_for: mulai sesudah berkas itu ada; after: pola SQL (regex); sesudah query pertama yang cocok selesai, tulis berkas `signal`,
 *   lalu tahan transaksi selama `hold_ms` atau sampai berkas `hold_until` ada; done: berkas yang ditulis saat proses selesai.
 */
require __DIR__.'/../../vendor/autoload.php';

const MARKER_TIMEOUT_SECONDS = 20;

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

// Proses anak tidak memuat phpunit.xml; jangan pernah menulis ke database development.
if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || DB::connection()->getDatabaseName() !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Schedule reconciliation concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Schedule reconciliation concurrency process connected to an unexpected database.');
}

$waitFor = function (string $marker): void {
    for ($deadline = microtime(true) + MARKER_TIMEOUT_SECONDS; ! file_exists($marker); usleep(5_000)) {
        clearstatcache(true, $marker);
        if (microtime(true) > $deadline) {
            throw new RuntimeException("Marker was never written: {$marker}");
        }
    }
};

Date::setTestNow(CarbonImmutable::parse(stream_get_contents(STDIN)));
[, $mode, $actorId, $json, $orderJson] = $argv;
$actor = User::query()->findOrFail($actorId);
$data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
$order = json_decode($orderJson, true, flags: JSON_THROW_ON_ERROR);

$isSignalled = false;
DB::listen(function (QueryExecuted $query) use ($order, $waitFor, &$isSignalled): void {
    if ($isSignalled || ! isset($order['after']) || preg_match($order['after'], $query->sql) !== 1) {
        return;
    }
    $isSignalled = true;
    touch($order['signal']);
    isset($order['hold_until']) ? $waitFor($order['hold_until']) : usleep($order['hold_ms'] * 1_000);
});
if (isset($order['wait_for'])) {
    $waitFor($order['wait_for']);
}

try {
    match ($mode) {
        'schedule' => $app->make(SavePracticeSchedule::class)->handle(PracticeSchedule::query()->findOrFail($data['id']), $data, $actor),
        'hours' => $app->make(UpdateBranchOpeningHours::class)->handle(Branch::query()->findOrFail($data['branch_id']), $data['days'], $actor),
        'session' => $app->make(CreateManualSession::class)->handle($data, $actor),
        'shift' => $app->make(SaveSession::class)->handle(AppointmentSession::query()->findOrFail($data['id']), Arr::except($data, 'id'), $actor, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null)),
        'book' => $app->make(CreateStaffAppointment::class)->handle($actor, Patient::query()->findOrFail($data['patient_id']), AppointmentSession::query()->findOrFail($data['session_id'])),
        'cancel' => $app->make(CancelAppointment::class)->handle(Appointment::query()->findOrFail($data['appointment_id']), $actor, ['cancellation_reason' => 'Uji', 'by_staff' => true], new WhatsappSendChoice(false, null)),
        'call' => $app->make(StartAppointmentService::class)->handle(Appointment::query()->findOrFail($data['appointment_id']), $actor),
    };
    $accepted = true;
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    $counted = ['schedule' => 'start_time', 'hours' => 'days', 'session' => 'start_time', 'shift' => 'start_time', 'book' => 'appointment_session_id', 'call' => 'status'];
    if (array_keys($errors) !== [$counted[$mode] ?? null]) {
        throw $exception;
    }
    $accepted = false;
}
if (isset($order['done'])) {
    touch($order['done']);
}

echo json_encode(['database' => $database, 'accepted' => $accepted, 'errors' => $errors, 'signalled' => $isSignalled], JSON_THROW_ON_ERROR).PHP_EOL;
