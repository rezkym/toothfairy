<?php

use App\Actions\Admin\CreateTreatment;
use App\Actions\Admin\UpdateTreatment;
use App\Actions\MedicalRecords\ApproveMedicalChangeRequest;
use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Models\MedicalChangeRequest;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

const MARKER_TIMEOUT_SECONDS = 15;

// Lama pengelola menunggu simpanan dokter selesai. Habisnya waktu ini berarti dokter memang tertahan oleh kunci pengelola.
const DOCTOR_BLOCKED_SECONDS = 2;

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || DB::selectOne('select database() as database_name')->database_name !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Record and treatment bank process requires the testing database.');
}

/*
| `save` = dokter menyimpan pilihan (`$target` = id kunjungan, `$value` = id tindakan dipisah koma).
| `save-deadlock-once` = sama, tetapi percobaan pertama digagalkan saat menulis pilihan, lalu menunggu simpanan lain selesai.
| `approve` = dokter menyetujui permintaan perubahan (`$target` = id permintaan; `$value` tidak dipakai).
| `rename` = pengelola mengganti nama (`$target` = id tindakan, `$value` = nama baru); berhenti setelah barisnya terkunci.
| `create` = pengelola menambah tindakan bernama `$value`; ditahan oleh kunci baris milik proses test.
*/
[, $now, $mode, $actorId, $target, $value, $markers] = $argv;
Date::setTestNow(CarbonImmutable::parse($now));

$wait = function (string $marker, int $seconds): bool {
    for ($deadline = microtime(true) + $seconds; ! is_file($marker); usleep(5_000)) {
        if (microtime(true) > $deadline) {
            return false;
        }
        clearstatcache();
    }

    return true;
};

$isDoctor = $mode === 'approve' || str_starts_with($mode, 'save');

// Berapa kali transaksi Action dijalankan: lebih dari satu berarti diulang.
$attempts = 0;
Event::listen(TransactionBeginning::class, function () use (&$attempts): void {
    $attempts++;
});

$isFailed = false;
DB::beforeExecuting(function (string $query) use ($mode, $isDoctor, $markers, &$isFailed): void {
    if ($isDoctor && str_starts_with($query, 'insert into `medical_record_treatments`')) {
        touch($markers.'/doctor-inserting');
        if ($mode === 'save-deadlock-once' && ! $isFailed) {
            $isFailed = true;

            // Pesan yang sama dengan galat 1213 MySQL, sehingga Laravel memperlakukannya sebagai deadlock.
            throw new RuntimeException('Deadlock found when trying to get lock');
        }
    }
    if ($mode === 'create' && str_contains($query, 'from `treatments`') && str_contains($query, 'for update')) {
        touch($markers.'/manager-scanning');
    }
});

$isHeld = false;
DB::listen(function (QueryExecuted $query) use ($mode, $markers, $wait, &$isHeld): void {
    if ($mode !== 'rename' || $isHeld || ! str_contains($query->sql, 'from `treatments`') || ! str_contains($query->sql, 'for update')) {
        return;
    }
    $isHeld = true;
    touch($markers.'/manager-holding');
    if (! $wait($markers.'/doctor-inserting', MARKER_TIMEOUT_SECONDS)) {
        throw new RuntimeException('The doctor process never reached its insert.');
    }
    $wait($markers.'/doctor-done', DOCTOR_BLOCKED_SECONDS);
});

Event::listen(TransactionRolledBack::class, function () use ($mode, $markers, $wait): void {
    if ($mode !== 'save-deadlock-once' || is_file($markers.'/doctor-rolled-back')) {
        return;
    }
    touch($markers.'/doctor-rolled-back');
    if (! $wait($markers.'/other-saved', MARKER_TIMEOUT_SECONDS)) {
        throw new RuntimeException('The other save never finished.');
    }
});

$actor = User::query()->findOrFail((int) $actorId);
$errorFields = [];

try {
    match ($mode) {
        'save', 'save-deadlock-once' => $app->make(SaveMedicalRecord::class)->handle(Visit::query()->findOrFail((int) $target), ['treatment_ids' => array_map(intval(...), explode(',', $value))], $actor, 0),
        'approve' => $app->make(ApproveMedicalChangeRequest::class)->handle(MedicalChangeRequest::query()->findOrFail((int) $target), $actor),
        'rename' => $app->make(UpdateTreatment::class)->handle(Treatment::query()->findOrFail((int) $target), ['name' => $value], $actor),
        'create' => $app->make(CreateTreatment::class)->handle(['name' => $value], $actor),
    };
    $error = null;
} catch (Throwable $exception) {
    // Galat dilaporkan ke test induk sebagai hasil, supaya hasil kedua proses terbaca.
    $error = $exception::class.': '.$exception->getMessage();
    $errorFields = $exception instanceof ValidationException ? array_keys($exception->errors()) : [];
}
touch($markers.'/'.($isDoctor ? 'doctor' : 'manager').'-done');

echo json_encode(['error' => $error, 'error_fields' => $errorFields, 'attempts' => $attempts], JSON_THROW_ON_ERROR).PHP_EOL;
