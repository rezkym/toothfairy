<?php

use App\Actions\MedicalRecords\SaveFollowUp;
use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Actions\MedicalRecords\SaveOdontogram;
use App\Actions\Periodontal\SavePeriodontalTooth;
use App\Models\FollowUp;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

if (! $app->environment('testing')
    || config('database.default') !== 'mysql'
    || DB::connection()->getDatabaseName() !== 'toothfairy_poli_gigi_testing'
    || DB::selectOne('select database() as database_name')->database_name !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Clinical save concurrency process requires the testing database.');
}

[, $kind, $visitId, $actorId, $baseVersion, $value, $pauseMilliseconds] = $argv;
$visit = Visit::query()->findOrFail($visitId);
$actor = User::query()->findOrFail($actorId);
$baseVersion = (int) $baseVersion;

// Jeda sesudah tiap query periodontal, supaya dua proses pasti bertumpang tindih saat masing-masing memegang kuncinya.
DB::listen(function (QueryExecuted $query) use ($pauseMilliseconds): void {
    if (str_contains($query->sql, 'periodontal_')) {
        usleep((int) $pauseMilliseconds * 1000);
    }
});

fwrite(STDOUT, 'ready'.PHP_EOL);

try {
    match ($kind) {
        'medical_record' => $app->make(SaveMedicalRecord::class)->handle($visit, ['diagnosis' => $value], $actor, $baseVersion),
        'odontogram' => $app->make(SaveOdontogram::class)->handle($visit, [['tooth_number' => 16, 'surface' => null, 'tooth_condition_id' => (int) $value, 'note' => null]], $actor, $baseVersion),
        'periodontal' => $app->make(SavePeriodontalTooth::class)->handle($visit, (int) $value, ['base_version' => $baseVersion, 'sites' => [['site' => 'mid_buccal', 'probing_depth_mm' => 4]]], $actor),
        'follow_up' => $app->make(SaveFollowUp::class)->handle($visit, FollowUp::query()->where('visit_id', $visit->id)->sole(), ['note' => $value, 'base_version' => $baseVersion], $actor),
    };
} catch (ValidationException $exception) {
    fwrite(STDOUT, 'rejected:'.implode(',', array_keys($exception->errors())).PHP_EOL);
    exit(0);
}

fwrite(STDOUT, 'saved'.PHP_EOL);
