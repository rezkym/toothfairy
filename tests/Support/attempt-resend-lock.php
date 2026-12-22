<?php

use App\Actions\Admin\ResendAppointmentWhatsapp;
use App\Actions\Queue\CheckInAppointment;
use App\Actions\Queue\SaveSessionDelay;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\SessionDelayReason;
use App\Models\AppointmentWhatsappMessage;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

const FIRST_LOCK_PAUSE_SECONDS = 2;
const START_TIMEOUT_SECONDS = 30;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'mysql' || DB::connection()->getDatabaseName() !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Database uji tidak cocok.');
}
set_exception_handler(function (Throwable $error): never {
    fwrite(STDERR, explode(' (Connection:', $error->getMessage())[0]);
    exit(1);
});
[, $dir, $side, $action, $first, $userId, $linkId, $history] = $argv;
Carbon::setTestNow('2036-11-10 02:10:00 UTC');
$actor = User::findOrFail($userId);
Auth::guard('web')->setUser($actor);
$link = AppointmentWhatsappMessage::findOrFail($linkId);
$appointment = $link->appointment;
$session = $appointment->session;
function waitMarker(string $path, int $seconds): bool
{
    $until = microtime(true) + $seconds;
    while (! is_file($path) && microtime(true) < $until) {
        usleep(1000);
    }

    return is_file($path);
}
$other = 1 - (int) $side;
DB::listen(function (QueryExecuted $query) use ($dir, $side, $other, $action) {
    // Panggil mengunci dokter lebih dulu. Urutan dengan Kirim ulang baru ditentukan oleh kunci sesi.
    if ($action === 'call' && ! str_contains($query->sql, 'appointment_sessions')) {
        return;
    }
    if (! str_contains(strtolower($query->sql), 'for update') || is_file("$dir/lock$side")) {
        return;
    }
    touch("$dir/lock$side");
    waitMarker("$dir/lock$other", FIRST_LOCK_PAUSE_SECONDS);
});
touch("$dir/ready$side");
if (! waitMarker("$dir/ready$other", START_TIMEOUT_SECONDS) || ($first !== 'both' && $first !== $side && ! waitMarker("$dir/lock$other", START_TIMEOUT_SECONDS))) {
    throw new RuntimeException('Anak lain belum siap.');
}
if ($action === 'resend') {
    echo app(ResendAppointmentWhatsapp::class)->handle($actor, $link)?->value ?? 'success';
} elseif ($action === 'send') {
    $request = Request::create(route('staff.queue.delay.whatsapp', $session, false), 'POST', ['history_ids' => [(int) $history]]);
    $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
    if ($response->getStatusCode() !== 302 || $request->session()->has('errors')) {
        throw new RuntimeException('Kirim gagal '.$response->getStatusCode().' '.$response->exception?->getMessage());
    }
} else {
    match ($action) {
        'change' => app(SaveSessionDelay::class)->handle($session, ['minutes' => 60, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false], $actor),
        'check' => app(CheckInAppointment::class)->handle($appointment, $actor),
        'call' => app(StartAppointmentService::class)->handle($appointment, $actor),
    };
}
