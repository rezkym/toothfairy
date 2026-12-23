<?php

use App\Models\Branch;
use App\Models\Treatment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Activitylog\Models\Activity;

/*
| D-997 (domains/06-clinical-records/spec-bank-tindakan.md §4, data.md §6.3): dua orang menambah nama yang sama bersamaan;
| tepat satu berhasil dan yang lain mendapat galat isian nama. Indeks unik tidak menjangkau pasangan lingkup berbeda, jadi
| kunci baris klinik yang menjaganya.
*/
it('D-997, D-998: dua proses menambah nama sama serentak; tepat satu berhasil', function (string $secondScope) {
    $this->travelTo(CarbonImmutable::parse('2036-12-01 03:00:00', 'UTC'));
    expect(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $branch = Branch::factory()->create(['name' => 'Cabang Timur']);
    $superadmin = fn (): string => (string) User::factory()->create()->assignRole('superadmin')->id;
    $writers = [
        [$superadmin(), ''],
        $secondScope === 'superadmin' ? [$superadmin(), ''] : [(string) User::factory()->adminOf($branch)->create()->id, (string) $branch->id],
    ];
    $markers = [tempnam(sys_get_temp_dir(), 'treatment'), tempnam(sys_get_temp_dir(), 'treatment')];
    array_map(unlink(...), $markers);

    try {
        $results = Process::pool(function (Pool $pool) use ($writers, $markers): void {
            foreach ($writers as $index => [$actorId, $branchId]) {
                $pool->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->command([PHP_BINARY, base_path('tests/Support/attempt-treatment-name.php'), now()->toIso8601String(), $actorId, $branchId,
                    'Paket scaling anak', $markers[$index], $markers[1 - $index]]);
            }
        })->start()->wait();
    } finally {
        array_map(unlink(...), array_filter($markers, is_file(...)));
    }

    $outputs = [];
    foreach ($results as $result) {
        expect($result->exitCode())->toBe(0, $result->errorOutput());
        $outputs[] = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
    }
    $saved = Treatment::query()->where('name', 'Paket scaling anak')->where('is_active', true)->get();
    expect(array_column($outputs, 'accepted'))->toEqualCanonicalizing([true, false])->and($saved)->toHaveCount(1);

    $message = $saved->first()->branch_id === null
        ? 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'
        : 'Nama ini sudah dipakai tindakan di Cabang Timur.';
    expect(array_merge(...array_column($outputs, 'errors')))->toBe(['name' => [$message]])
        ->and(Activity::query()->where('log_name', 'treatments')->count())->toBe(1);
})->with([
    'dua Superadmin' => ['superadmin'],
    'Superadmin dan Admin cabang' => ['admin'],
]);
