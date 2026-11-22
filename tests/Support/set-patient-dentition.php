<?php

use App\Actions\Periodontal\SetPatientDentition;
use App\Enums\Dentition;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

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
    throw new RuntimeException('Dentition concurrency process requires the testing database.');
}

$visit = Visit::query()->findOrFail($argv[1]);
$doctor = User::query()->findOrFail($argv[2]);
fwrite(STDOUT, 'ready'.PHP_EOL);

$app->make(SetPatientDentition::class)->handle($visit, Dentition::from($argv[3]), $doctor);
fwrite(STDOUT, 'saved'.PHP_EOL);
