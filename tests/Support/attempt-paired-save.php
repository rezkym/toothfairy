<?php

use App\Actions\Admin\UpdateDoctorBranches;
use App\Actions\Admin\UpdateDoctorBranchStatus;
use App\Actions\Assistants\AcceptAssistantInvite;
use App\Actions\Assistants\CompleteAssignmentOnboarding;
use App\Actions\Assistants\CreateAssistantInvite;
use App\Actions\Assistants\RevokeAssignment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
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
