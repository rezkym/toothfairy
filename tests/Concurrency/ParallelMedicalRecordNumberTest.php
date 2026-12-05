<?php

use App\Models\NumberSequence;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

it('TC-49: membuat sepuluh No. RM paralel tanpa ganda di database testing', function (?int $lastNumber) {
    $this->travelTo(CarbonImmutable::parse('2026-11-07 10:00:00', 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    if ($lastNumber !== null) {
        NumberSequence::factory()->create(['key' => 'medical_record:2026', 'last_number' => $lastNumber]);
    }

    $results = Process::pool(function (Pool $pool): void {
        foreach (range(1, 10) as $processNumber) {
            $pool->path(base_path())->env([
                'APP_ENV' => 'testing',
                'APP_MAINTENANCE_DRIVER' => 'file',
                'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'toothfairy_poli_gigi_testing',
                'DB_URL' => '',
                'CACHE_STORE' => 'array',
                'QUEUE_CONNECTION' => 'sync',
                'SESSION_DRIVER' => 'array',
            ])->command([PHP_BINARY, base_path('tests/Support/create-patient.php'), now()->toIso8601String()]);
        }
    })->start()->wait();

    $numbers = [];
    foreach ($results as $result) {
        expect($result->exitCode())->toBe(0, $result->errorOutput());
        $output = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
        expect($output['database'])->toBe('toothfairy_poli_gigi_testing');
        $numbers[] = $output['medical_record_number'];
    }

    $expectedNumbers = array_map(
        fn (int $number): string => sprintf('RM-2026-%05d', $number),
        range(($lastNumber ?? 0) + 1, ($lastNumber ?? 0) + 10),
    );
    expect($numbers)->toHaveCount(10)->toEqualCanonicalizing($expectedNumbers);
    expect(array_unique($numbers))->toHaveCount(10);
    expect(Patient::query()->pluck('medical_record_number')->all())->toEqualCanonicalizing($expectedNumbers);
    $this->assertDatabaseCount('patients', 10);
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => ($lastNumber ?? 0) + 10]);
})->with([
    'membuat urutan awal secara bersamaan' => [null],
    'melewati batas lima digit pada urutan yang sudah ada' => [99995],
]);
