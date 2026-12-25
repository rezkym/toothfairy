<?php

use App\Actions\Admin\ChangeInactiveUserPhone;
use App\Actions\Admin\UpdateDoctorBranches;
use App\Actions\Admin\UpdateDoctorBranchStatus;
use App\Actions\Appointments\CreateOnlineAppointment;
use App\Actions\Assistants\AcceptAssistantInvite;
use App\Actions\Assistants\CompleteAssignmentOnboarding;
use App\Actions\Assistants\CreateAssistantInvite;
use App\Actions\Assistants\RevokeAssignment;
use App\Actions\Auth\ChangePhone;
use App\Actions\Auth\ChangeProfileName;
use App\Actions\Patients\AddFamilyMember;
use App\Actions\Periodontal\SetPatientDentition;
use App\Actions\Schedules\UpdateSession;
use App\Enums\Dentition;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
    throw new RuntimeException('Paired save concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Paired save concurrency process connected to an unexpected database.');
}

$waitFor = function (string $marker, float $seconds): bool {
    for ($deadline = microtime(true) + $seconds; ! file_exists($marker); usleep(random_int(1_000, 5_000))) {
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

$rivalSeen = null;
$isSignalled = false;
DB::listen(function (QueryExecuted $query) use ($order, $waitFor, &$isSignalled, &$rivalSeen): void {
    if ($isSignalled || ! isset($order['after']) || preg_match($order['after'], $query->sql) !== 1) {
        return;
    }
    $isSignalled = true;
    touch($order['signal']);
    if (isset($order['hold_until'])) {
        $rivalSeen = $waitFor($order['hold_until'], 1.0);
    }
});
if (isset($order['wait_for']) && ! $waitFor($order['wait_for'], MARKER_TIMEOUT_SECONDS)) {
    throw new RuntimeException("Marker was never written: {$order['wait_for']}");
}

$errors = [];
$accepted = false;
try {
    match ($mode) {
        'update-branches' => app(UpdateDoctorBranches::class)->handle(Doctor::findOrFail($data['doctor_id']), $data['branch_ids'], $actor),
        'onboarding' => app(CompleteAssignmentOnboarding::class)->handle(DoctorAssistantAssignment::findOrFail($data['assignment_id']), $data['attributes'], $actor),
        'accept-invite' => app(AcceptAssistantInvite::class)->handle($data['code'], $actor),
        'create-invite' => app(CreateAssistantInvite::class)->handle($data, $actor),
        'practice-status' => app(UpdateDoctorBranchStatus::class)->handle(Doctor::findOrFail($data['doctor_id']), Branch::findOrFail($data['branch_id']), false, $actor),
        'revoke-assignment' => app(RevokeAssignment::class)->handle(DoctorAssistantAssignment::findOrFail($data['assignment_id']), $actor),
        'change-name' => app(ChangeProfileName::class)->handle($actor, $data['name']),
        'change-phone' => app(ChangePhone::class)->handle($actor, $data['phone']),
        'inactive-phone' => app(ChangeInactiveUserPhone::class)->handle(User::findOrFail($data['user_id']), $data['phone'], 'Uji', $actor),
        'online-booking' => app(CreateOnlineAppointment::class)->handle($actor, Patient::findOrFail($data['patient_id']), AppointmentSession::findOrFail($data['session_id'])),
        'add-family' => app(AddFamilyMember::class)->handle(User::findOrFail($data['user_id']), $data['attributes'], $actor, AppointmentSession::findOrFail($data['session_id'])),
        'set-dentition' => app(SetPatientDentition::class)->handle(Visit::findOrFail($data['visit_id']), Dentition::from($data['dentition']), $actor),
        'shift-session' => app(UpdateSession::class)->handle(AppointmentSession::findOrFail($data['session_id']), ['start_time' => '15:00', 'end_time' => '16:00'], $actor, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null)),
    };
    $accepted = true;
} catch (ValidationException $exception) {
    $errors = $exception->errors();
    if ($mode !== 'onboarding' || array_keys($errors) !== ['assignment']) {
        throw $exception;
    }
} catch (AuthorizationException $exception) {
    if ($mode !== 'onboarding') {
        throw $exception;
    }
    $errors = ['authorization' => $exception->status()];
}

echo json_encode([
    'database' => $database, 'accepted' => $accepted, 'errors' => $errors,
    'signalled' => $isSignalled, 'rival_seen' => $rivalSeen,
], JSON_THROW_ON_ERROR).PHP_EOL;
