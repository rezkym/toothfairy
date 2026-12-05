<?php

use App\Actions\Patients\CreatePatient;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Exception pada skrip mandiri harus membuat proses gagal, agar test induk menerima sebabnya.
set_exception_handler(function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

// phpunit.xml tidak dimuat proses anak; tolak konfigurasi selain database test sebelum menulis.
if (! $app->environment('testing')
    || config('database.default') !== 'mysql'
    || DB::connection()->getDatabaseName() !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Patient concurrency process requires the testing database.');
}

$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Patient concurrency process connected to an unexpected database.');
}

Date::setTestNow(CarbonImmutable::parse($argv[1]));
$patient = $app->make(CreatePatient::class)->handle(Patient::factory()->raw());

echo json_encode([
    'database' => $database,
    'medical_record_number' => $patient->medical_record_number,
], JSON_THROW_ON_ERROR).PHP_EOL;
