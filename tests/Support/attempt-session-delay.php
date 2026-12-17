<?php

use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\MarkLateAppointments;
use App\Actions\Queue\SaveSessionDelay;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses anak test Concurrency jadwal mundur (domains/03-schedule-sessions/data.md §3).
 *
 *   delay    <id petugas> <JSON {session_id, minutes, apply_to_following}>  pasang atau ubah jadwal mundur; galat yang dihitung: `status`, `minutes`
 *   call     <id petugas> <JSON {appointment_id}>                           Panggil pasien; galat yang dihitung: `status`
 *   complete <id petugas> <JSON {appointment_id}>                           Selesai; tidak boleh ditolak
 *   late     <id petugas> <JSON {session_id}>                               evaluasi Terlambat satu sesi (`MarkLateAppointments::handle`); tidak boleh ditolak
 *
 * Argumen ke-4 (JSON) mengatur urutan antarproses dengan berkas penanda, sama dengan `attempt-appointment-lock-order.php`:
 *   wait_for: mulai sesudah berkas itu ada; after: pola SQL (regex); sesudah query pertama yang cocok selesai, tulis berkas `signal`,
 *   lalu tahan transaksi sampai berkas `hold_until` ada, paling lama `hold_ms`.
 */
require __DIR__.'/../../vendor/autoload.php';

const DELAY_MARKER_TIMEOUT_SECONDS = 20;

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

// Proses anak tidak memuat phpunit.xml; jangan pernah menulis ke database development.
if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || DB::connection()->getDatabaseName() !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Session delay concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Session delay concurrency process connected to an unexpected database.');
}

$waitFor = function (string $marker, float $seconds): bool {
    for ($deadline = microtime(true) + $seconds; ! file_exists($marker); usleep(5_000)) {
        clearstatcache(true, $marker);
        if (microtime(true) > $deadline) {
            return false;
        }
    }

    return true;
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
    if (isset($order['hold_until'])) {
        $waitFor($order['hold_until'], $order['hold_ms'] / 1_000);
    }
});
if (isset($order['wait_for']) && ! $waitFor($order['wait_for'], DELAY_MARKER_TIMEOUT_SECONDS)) {
    throw new RuntimeException("Marker was never written: {$order['wait_for']}");
}

try {
    match ($mode) {
        'delay' => $app->make(SaveSessionDelay::class)->handle(AppointmentSession::query()->findOrFail($data['session_id']), [
            'minutes' => $data['minutes'], 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => $data['apply_to_following'],
        ], $actor),
        'call' => $app->make(StartAppointmentService::class)->handle(Appointment::query()->findOrFail($data['appointment_id']), $actor),
        'complete' => $app->make(CompleteAppointment::class)->handle(Appointment::query()->findOrFail($data['appointment_id']), $actor),
        'late' => $app->make(MarkLateAppointments::class)->handle(AppointmentSession::query()->findOrFail($data['session_id'])),
    };
    $accepted = true;
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    $counted = ['delay' => ['status', 'minutes'], 'call' => ['status']];
    if (array_keys($errors) !== array_intersect(array_keys($errors), $counted[$mode] ?? [])) {
        throw $exception;
    }
    $accepted = false;
}

echo json_encode(['database' => $database, 'accepted' => $accepted, 'errors' => $errors, 'signalled' => $isSignalled], JSON_THROW_ON_ERROR).PHP_EOL;
