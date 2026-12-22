<?php

use App\Actions\Queue\RemoveSessionDelay;
use App\Actions\Queue\SaveSessionDelay;
use App\Actions\Queue\SendSessionDelayWhatsapp;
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
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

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

Queue::fake();
try {
    match ($mode) {
        'delay' => $app->make(SaveSessionDelay::class)->handle(AppointmentSession::query()->findOrFail($data['session_id']), [
            'minutes' => $data['minutes'], 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => $data['apply_to_following'],
        ], $actor),
        'call' => $app->make(StartAppointmentService::class)->handle(Appointment::query()->findOrFail($data['appointment_id']), $actor),
        'send' => $app->make(SendSessionDelayWhatsapp::class)->handle(AppointmentSession::query()->findOrFail($data['session_id']), [$data['history_id']], $actor),
        'remove' => $app->make(RemoveSessionDelay::class)->handle(AppointmentSession::query()->findOrFail($data['session_id']), $actor),
    };
    $accepted = true;
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    $counted = ['send' => ['status'], 'delay' => ['status', 'minutes'], 'call' => ['status']];
    if (array_keys($errors) !== array_intersect(array_keys($errors), $counted[$mode] ?? [])) {
        throw $exception;
    }
    $accepted = false;
}

echo json_encode(['database' => $database, 'accepted' => $accepted, 'errors' => $errors, 'signalled' => $isSignalled], JSON_THROW_ON_ERROR).PHP_EOL;
