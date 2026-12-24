<?php

use App\Models\Branch;
use App\Models\Treatment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Activitylog\Models\Activity;

/**
 * Menjalankan dua penulis nama "Paket scaling anak" serentak, masing-masing di proses sendiri. Dengan `$inOrder` penulis
 * kedua baru mulai sesudah penulis pertama sampai di titik hentinya.
 *
 * @param  list<array{string, string, string}>  $writers  id pelaku, mode skrip, sasaran mode
 * @return list<array{database: string, accepted: bool, errors: array<string, list<string>>}>
 */
function attemptTreatmentNames(array $writers, bool $inOrder = false): array
{
    $markers = [tempnam(sys_get_temp_dir(), 'treatment'), tempnam(sys_get_temp_dir(), 'treatment')];
    array_map(unlink(...), $markers);

    try {
        $results = Process::pool(function (Pool $pool) use ($writers, $markers, $inOrder): void {
            foreach ($writers as $index => [$actorId, $mode, $target]) {
                $pool->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->command([PHP_BINARY, base_path('tests/Support/attempt-treatment-name.php'), now()->toIso8601String(), $actorId, $mode, $target,
                    'Paket scaling anak', $markers[$index], $markers[1 - $index], $inOrder && $index === 1 ? 'after-other' : 'now']);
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

    return $outputs;
}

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
    $outputs = attemptTreatmentNames(array_map(fn (array $writer): array => [$writer[0], 'create', $writer[1]], $writers));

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

/*
| spec-bank-tindakan.md §4 butir 4: Superadmin menambah nama untuk semua cabang saat Admin mengaktifkan tindakan cabangnya
| yang bernama sama. Pencarian bentrok Superadmin memindai seluruh tabel dan mengunci tiap baris yang dilewati, jadi bila
| pengaktifan berhenti setelah pencarian bentroknya, kunci baris InnoDB sudah menggilirkan keduanya walau kunci klinik
| hilang. Karena itu pengaktifan berhenti setelah barisnya terkunci, dan ada tindakan lain ber-id lebih kecil: tanpa kunci
| klinik, penambahan mengunci tindakan itu lalu menunggu baris Admin, sementara pencarian Admin menunggu tindakan itu
| (deadlock). Penambahan lebih dulu tidak bisa dibuat gagal dengan cara ini, jadi kasus itu menguji pesan, bukan penjaga kunci.
*/
it('D-997, D-998: tambah dan aktifkan nama sama serentak; hanya yang lebih dulu berhasil', function (string $first, array $errors) {
    $this->travelTo(CarbonImmutable::parse('2036-12-01 03:00:00', 'UTC'));
    expect(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $branch = Branch::factory()->create(['name' => 'Cabang Timur']);
    $superadmin = User::factory()->create()->assignRole('superadmin');
    $admin = User::factory()->adminOf($branch)->create();
    Treatment::factory()->create(['name' => 'Paket keluarga']);
    $own = Treatment::factory()->forBranch($branch)->inactive()->create(['name' => 'Paket scaling anak']);
    $writers = [
        'create' => [(string) $superadmin->id, 'create', ''],
        'activate' => [(string) $admin->id, 'activate', (string) $own->id],
    ];
    $second = $first === 'create' ? 'activate' : 'create';

    $outputs = attemptTreatmentNames([$writers[$first], $writers[$second]], inOrder: true);

    $saved = Treatment::query()->where('name', 'Paket scaling anak')->where('is_active', true)->get();
    expect(array_column($outputs, 'accepted'))->toBe([true, false])
        ->and($outputs[1]['errors'])->toBe($errors)
        ->and($saved->pluck('branch_id')->all())->toBe([$first === 'create' ? null : $branch->id])
        ->and(Activity::query()->where('log_name', 'treatments')->count())->toBe(1);
})->with([
    'pengaktifan lebih dulu (menjaga kunci)' => ['activate', ['name' => ['Nama ini sudah dipakai tindakan di Cabang Timur.']]],
    'penambahan lebih dulu (menguji pesan)' => ['create', ['is_active' => ['Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.']]],
]);
