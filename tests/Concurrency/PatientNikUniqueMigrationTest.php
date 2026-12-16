<?php

use App\Models\Patient;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| PK-20, D-517, D-666 (domains/01-auth-account/data.md §1): migration NIK unik berhenti dengan daftar tersamar bila ada NIK ganda, tanpa
| mengubah data atau indeks.
|
| Berada di tests/Concurrency karena perintah ubah tabel MySQL langsung commit, sehingga tidak bisa memakai transaksi RefreshDatabase.
*/

function patientNikMigration(): Migration
{
    return require database_path('migrations/2026_12_17_100000_make_patients_nik_unique.php');
}

/** @return list<string> */
function patientIndexNames(): array
{
    return collect(Schema::getIndexes('patients'))->pluck('name')->sort()->values()->all();
}

/** @return list<array<string, mixed>> */
function patientRows(): array
{
    return DB::table('patients')->orderBy('id')->get()->map(fn (stdClass $row): array => (array) $row)->all();
}

/** @param list<string|null> $niks */
function patientsWithNiks(array $niks): array
{
    return array_map(fn (?string $nik): Patient => Patient::factory()->create(['nik' => $nik, 'updated_at' => '2026-01-02 03:04:05']), $niks);
}

function patientNikMigrationError(): string
{
    try {
        patientNikMigration()->up();
    } catch (RuntimeException $exception) {
        return $exception->getMessage();
    }

    return 'migration berhasil';
}

afterEach(function () {
    // Skema dipulihkan walau test gagal di tengah; tabel hanya berisi pasien buatan test ini.
    if (! Schema::hasIndex('patients', 'patients_nik_unique')) {
        DB::table('patients')->update(['nik' => null]);
        patientNikMigration()->up();
    }
});

it('PK-20, D-666: up mengganti indeks NIK biasa dengan indeks unik dan down mengembalikannya, data tetap', function () {
    patientsWithNiks(['1371010101800001', null, null]);
    $rows = patientRows();

    patientNikMigration()->down();
    expect(Schema::hasIndex('patients', 'patients_nik_index'))->toBeTrue()
        ->and(Schema::hasIndex('patients', 'patients_nik_unique'))->toBeFalse();

    patientNikMigration()->up();
    expect(Schema::hasIndex('patients', 'patients_nik_unique', 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('patients', 'patients_nik_index'))->toBeFalse()
        ->and(patientRows())->toBe($rows);
});

it('PK-20, D-517, D-666: up gagal dengan NIK tersamar, ID, dan No. RM bila NIK dipakai lebih dari satu pasien, tanpa mengubah data', function () {
    patientNikMigration()->down();
    [$first, $second, $other] = patientsWithNiks(['1371010101800001', '1371010101800001', '1371010101800002']);
    $rows = patientRows();
    $indexes = patientIndexNames();

    $message = patientNikMigrationError();

    expect($message)->toContain('NIK ••••••••••••0001')
        ->and($message)->toContain("ID {$first->id} (No. RM {$first->medical_record_number})")
        ->and($message)->toContain("ID {$second->id} (No. RM {$second->medical_record_number})")
        ->and($message)->not->toContain('1371010101800001')
        ->and($message)->not->toContain($other->medical_record_number)
        ->and(patientRows())->toBe($rows)
        ->and(patientIndexNames())->toBe($indexes);
});

it('PK-20, D-666: up melaporkan string kosong ganda sebagai "NIK kosong", tanpa mengubah data', function () {
    patientNikMigration()->down();
    [$first, $second] = patientsWithNiks(['', '', null, null]);
    $rows = patientRows();
    $indexes = patientIndexNames();

    $message = patientNikMigrationError();

    expect($message)->toContain('NIK kosong')
        ->and($message)->toContain("ID {$first->id} (No. RM {$first->medical_record_number})")
        ->and($message)->toContain("ID {$second->id} (No. RM {$second->medical_record_number})")
        ->and(patientRows())->toBe($rows)
        ->and(patientIndexNames())->toBe($indexes);
});
