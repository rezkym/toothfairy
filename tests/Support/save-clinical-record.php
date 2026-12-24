<?php

use App\Actions\MedicalRecords\SaveFollowUp;
use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Actions\MedicalRecords\SaveOdontogram;
use App\Actions\Periodontal\SavePeriodontalTooth;
use App\Models\FollowUp;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

const BARRIER_TIMEOUT_SECONDS = 10;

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

[, $kind, $visitId, $actorId, $baseVersion, $value, $barrierDirectory, $parties] = $argv;
$visit = Visit::query()->findOrFail($visitId);
$actor = User::query()->findOrFail($actorId);
$baseVersion = (int) $baseVersion;

/*
 * Titik temu: tepat sebelum INSERT pertama ke tabel isi, tiap proses memberi tanda lalu menunggu proses lain. Semua kunci sebelum INSERT itu
 * sudah dipegang, sehingga tumpang tindihnya pasti tanpa jeda waktu. Folder penanda kosong = tanpa titik temu.
 */
$hasArrived = false;
// Pilihan tindakan bertemu di INSERT pilihan, yaitu sesudah catatan baru ditulis, supaya kedua kunci FK ke bank tindakan diambil bersamaan.
$contentTables = $kind === 'treatment_choices' ? 'medical_record_treatments' : 'medical_records|odontogram_entries|periodontal_measurements';
DB::beforeExecuting(function (string $query) use ($barrierDirectory, $parties, $contentTables, &$hasArrived): void {
    if ($barrierDirectory === '' || $hasArrived || preg_match('/^insert into `('.$contentTables.')`/', $query) !== 1) {
        return;
    }
    $hasArrived = true;
    touch($barrierDirectory.'/'.getmypid());
    for ($deadline = microtime(true) + BARRIER_TIMEOUT_SECONDS; count(glob($barrierDirectory.'/*')) < (int) $parties; usleep(5_000)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Titik temu sebelum INSERT tidak tercapai dalam '.BARRIER_TIMEOUT_SECONDS.' detik.');
        }
    }
});

fwrite(STDOUT, 'ready'.PHP_EOL);

try {
    match ($kind) {
        'medical_record' => $app->make(SaveMedicalRecord::class)->handle($visit, ['diagnosis' => $value], $actor, $baseVersion),
        'treatment_choices' => $app->make(SaveMedicalRecord::class)->handle($visit, ['treatment_ids' => array_map(intval(...), explode(',', $value))], $actor, $baseVersion),
        'odontogram' => $app->make(SaveOdontogram::class)->handle($visit, [['tooth_number' => 16, 'surface' => null, 'tooth_condition_id' => (int) $value, 'note' => null]], $actor, $baseVersion),
        'periodontal' => $app->make(SavePeriodontalTooth::class)->handle($visit, (int) $value, ['base_version' => $baseVersion, 'sites' => [['site' => 'mid_buccal', 'probing_depth_mm' => 4]]], $actor),
        'follow_up' => $app->make(SaveFollowUp::class)->handle($visit, FollowUp::query()->where('visit_id', $visit->id)->sole(), ['note' => $value, 'base_version' => $baseVersion], $actor),
    };
} catch (ValidationException $exception) {
    fwrite(STDOUT, 'rejected:'.implode(',', array_keys($exception->errors())).PHP_EOL);
    exit(0);
}

fwrite(STDOUT, 'saved'.PHP_EOL);
