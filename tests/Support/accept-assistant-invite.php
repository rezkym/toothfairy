<?php

use App\Actions\Assistants\AcceptAssistantInvite;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
    throw new RuntimeException('Invite concurrency process requires the testing database.');
}
$database = DB::selectOne('select database() as database_name')->database_name;
if ($database !== 'toothfairy_poli_gigi_testing') {
    throw new RuntimeException('Invite concurrency process connected to an unexpected database.');
}

try {
    $app->make(AcceptAssistantInvite::class)->handle(stream_get_contents(STDIN), User::query()->findOrFail($argv[1]));
    $accepted = true;
} catch (ValidationException $exception) {
    if (array_keys($exception->errors()) !== ['code']) {
        throw $exception;
    }
    $accepted = false;
}

echo json_encode(['database' => $database, 'accepted' => $accepted], JSON_THROW_ON_ERROR).PHP_EOL;
