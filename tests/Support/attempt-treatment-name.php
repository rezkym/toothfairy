<?php

use App\Actions\Admin\CreateTreatment;
use App\Actions\Admin\UpdateTreatment;
use App\Models\Treatment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Exception pada skrip mandiri harus membuat proses gagal, agar test induk menerima sebabnya.
set_exception_handler(function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

// phpunit.xml tidak dimuat proses anak; tolak konfigurasi selain database test sebelum menulis.
if (! $app->environment('testing') || config('database.default') !== 'mysql' || DB::connection()->getDatabaseName() !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Treatment name process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Treatment name process connected to an unexpected database.');
}

// `create` menambah nama baru (`$target` = id cabang, kosong = semua cabang); `activate` mengaktifkan tindakan ber-id `$target`.
[, $now, $actorId, $mode, $target, $name, $ownMarker, $otherMarker, $start] = $argv;
Date::setTestNow(CarbonImmutable::parse($now));

/*
| Berhenti sekali lalu menunggu proses lain paling lama dua detik. `create` berhenti tepat setelah pencarian bentrok (kueri
| `treatments` yang menyaring `is_active`); `activate` berhenti lebih awal, setelah baris yang diubah terkunci (alasannya di
| test). Tanpa kunci klinik proses lain berjalan selama jeda ini; dengan kunci ia tertahan sehingga jeda habis.
*/
$stopsAfter = $mode === 'activate' ? 'for update' : '`is_active` = ?';
DB::listen(function (QueryExecuted $query) use ($stopsAfter, $ownMarker, $otherMarker): void {
    if (! str_contains($query->sql, 'from `treatments`') || ! str_contains($query->sql, $stopsAfter) || is_file($ownMarker)) {
        return;
    }
    touch($ownMarker);
    $deadline = microtime(true) + 2;
    while (! is_file($otherMarker) && microtime(true) < $deadline) {
        usleep(5_000);
        clearstatcache();
    }
});

$actor = User::query()->findOrFail((int) $actorId);

// `after-other`: baru mulai sesudah proses lain sampai di titik hentinya, supaya urutannya pasti.
if ($start === 'after-other') {
    $deadline = microtime(true) + 10;
    while (! is_file($otherMarker)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('The other treatment name process never reached its stop point.');
        }
        usleep(5_000);
        clearstatcache();
    }
}

try {
    match ($mode) {
        'create' => $app->make(CreateTreatment::class)->handle(['name' => $name, ...($target === '' ? [] : ['branch_id' => (int) $target])], $actor),
        'activate' => $app->make(UpdateTreatment::class)->handle(Treatment::query()->findOrFail((int) $target), ['is_active' => true], $actor),
    };
    $errors = [];
} catch (ValidationException $exception) {
    $errors = $exception->errors();
}

echo json_encode(['database' => $database, 'accepted' => $errors === [], 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
