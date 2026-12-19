<?php

use App\Actions\Appointments\ApproveAppointment;
use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\RescheduleAppointment;
use App\Actions\Queue\StartAppointmentService;
use App\Actions\Schedules\UpdateSession;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses anak test Concurrency urutan kunci pendaftaran lawan simpan sesi dan Panggil (D-691,
 * domains/04-booking/data.md §3).
 *
 *   cancel     <id petugas> <JSON {appointment_id}>              batalkan pendaftaran; tidak boleh ditolak
 *   reschedule <id petugas> <JSON {appointment_id, session_id}>  pindah jadwal petugas; galat yang dihitung: `appointment_session_id`, `status`
 *   approve    <id petugas> <JSON {appointment_id}>              setujui pendaftaran; galat yang dihitung: `appointment_session_id`, `status`
 *   shift      <id petugas> <JSON {session_id}>                  geser jam sesi; galat yang dihitung: `start_time`
 *   call       <id petugas> <JSON {appointment_id}>              Panggil pasien; galat yang dihitung: `status`
 *
 * Argumen ke-4 (JSON) mengatur urutan antarproses dengan berkas penanda:
 *   wait_for: mulai sesudah berkas itu ada; after: pola SQL (regex); sesudah query pertama yang cocok selesai, tulis berkas `signal`,
 *   lalu tahan transaksi sampai berkas `hold_until` ada, paling lama `hold_ms` (batas tunggu, bukan jeda acak: sesudah perbaikan
 *   lawan tidak pernah mencapai titik tandanya selama transaksi ini memegang kunci dokter).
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
    throw new RuntimeException('Appointment lock order concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Appointment lock order concurrency process connected to an unexpected database.');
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
if (isset($order['wait_for']) && ! $waitFor($order['wait_for'], MARKER_TIMEOUT_SECONDS)) {
    throw new RuntimeException("Marker was never written: {$order['wait_for']}");
}

try {
    match ($mode) {
        'cancel' => $app->make(CancelAppointment::class)->handle(Appointment::query()->findOrFail($data['appointment_id']), $actor, ['cancellation_reason' => 'Uji', 'by_staff' => true], new WhatsappSendChoice(false, null)),
        'reschedule' => $app->make(RescheduleAppointment::class)->handle(
            Appointment::query()->findOrFail($data['appointment_id']), $actor, AppointmentSession::query()->findOrFail($data['session_id']), true, 'Uji', whatsapp: new WhatsappSendChoice(false, null),
        ),
        'approve' => $app->make(ApproveAppointment::class)->handle(Appointment::query()->findOrFail($data['appointment_id']), $actor, new WhatsappSendChoice(false, null)),
        'shift' => $app->make(UpdateSession::class)->handle(AppointmentSession::query()->findOrFail($data['session_id']), ['start_time' => '15:00', 'end_time' => '16:00'], $actor, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null)),
        'call' => $app->make(StartAppointmentService::class)->handle(Appointment::query()->findOrFail($data['appointment_id']), $actor),
    };
    $accepted = true;
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    $counted = ['reschedule' => ['appointment_session_id', 'status'], 'approve' => ['appointment_session_id', 'status'], 'shift' => ['start_time'], 'call' => ['status']];
    if (array_keys($errors) !== array_intersect(array_keys($errors), $counted[$mode] ?? [])) {
        throw $exception;
    }
    $accepted = false;
}

echo json_encode(['database' => $database, 'accepted' => $accepted, 'errors' => $errors, 'signalled' => $isSignalled], JSON_THROW_ON_ERROR).PHP_EOL;
