<?php

use App\Actions\Appointments\ApplyToSelectedAppointments;
use App\Actions\Appointments\ApproveAppointment;
use App\Actions\Queue\MarkAppointmentNoShow;
use App\Models\Appointment;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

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
    throw new RuntimeException('Selected appointments concurrency process requires the testing database.');
}

// Argumen: aksi (approve|no-show), id pengguna, id pendaftaran dipisah koma.
Date::setTestNow(CarbonImmutable::parse(stream_get_contents(STDIN)));
[, $kind, $actorId, $idList] = $argv;
$actor = User::query()->findOrFail($actorId);
$ids = array_map(intval(...), explode(',', $idList));
[$permission, $action] = match ($kind) {
    'approve' => ['appointments.manage', fn (Appointment $row, User $actor): Appointment => $app->make(ApproveAppointment::class)->handle($row, $actor, new WhatsappSendChoice(false, null))],
    'no-show' => ['queue.manage', fn (Appointment $row, User $actor): Appointment => $app->make(MarkAppointmentNoShow::class)->handle($row, $actor, new WhatsappSendChoice(false, null))],
};

$result = $app->make(ApplyToSelectedAppointments::class)->handle($ids, $actor, $permission, $action);

echo json_encode([
    'database' => DB::selectOne('select database() as database_name')->database_name,
    'processed' => $result->processedCount(), 'skipped' => $result->skippedCount(), 'reasons' => array_keys($result->skipReasons()),
], JSON_THROW_ON_ERROR).PHP_EOL;
