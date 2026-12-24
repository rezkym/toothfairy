<?php

use App\Models\MedicalRecord;
use App\Models\Treatment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Tabel `medical_record_treatments`: domains/06-clinical-records/data.md. Baris disisipkan langsung agar yang diuji hanya penjaga database.
*/

/** @return array<string, mixed> */
function medicalRecordTreatmentRow(): array
{
    return [
        'medical_record_id' => MedicalRecord::factory()->create()->id,
        'treatment_id' => Treatment::factory()->create(['name' => 'Scaling'])->id,
        'treatment_name' => 'Scaling',
        'recorded_by_user_id' => User::factory()->create()->id,
    ];
}

it('D-1026: kolom medical_record_treatments persis', function () {
    $columns = collect(Schema::getColumns('medical_record_treatments'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toBe([
        'id' => ['bigint unsigned', false, null, true],
        'medical_record_id' => ['bigint unsigned', false, null, false],
        'treatment_id' => ['bigint unsigned', false, null, false],
        'treatment_name' => ['varchar(100)', false, null, false],
        'recorded_by_user_id' => ['bigint unsigned', false, null, false],
        'superseded_at' => ['timestamp', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('D-1026: indeks (medical_record_id, superseded_at) tanpa indeks unik, dan tiga FK restrict', function () {
    $indexes = collect(Schema::getIndexes('medical_record_treatments'));
    $foreignKeys = collect(Schema::getForeignKeys('medical_record_treatments'))->map(fn (array $key): array => [
        $key['columns'], $key['foreign_table'], $key['foreign_columns'], $key['on_delete'],
    ])->all();

    // Indeks satu kolom untuk treatment_id dan recorded_by_user_id dibuat MySQL sendiri untuk FK-nya.
    $this->assertEqualsCanonicalizing(
        [['id'], ['medical_record_id', 'superseded_at'], ['treatment_id'], ['recorded_by_user_id']],
        $indexes->pluck('columns')->all(),
    );
    expect($indexes->filter(fn (array $index): bool => $index['unique'] && ! $index['primary']))->toBeEmpty();
    $this->assertEqualsCanonicalizing([
        [['medical_record_id'], 'medical_records', ['id'], 'restrict'],
        [['treatment_id'], 'treatments', ['id'], 'restrict'],
        [['recorded_by_user_id'], 'users', ['id'], 'restrict'],
    ], $foreignKeys);
});

it('D-1026: tiap FK menolak rujukan yang tidak ada', function (string $column) {
    $row = medicalRecordTreatmentRow();

    expect(fn () => DB::table('medical_record_treatments')->insert([...$row, $column => 999999]))->toThrow(QueryException::class);
    expect(DB::table('medical_record_treatments')->count())->toBe(0);
})->with(['medical_record_id', 'treatment_id', 'recorded_by_user_id']);

it('D-1026: induk yang dirujuk pilihan tidak dapat dihapus', function (string $table, string $column) {
    $row = medicalRecordTreatmentRow();
    DB::table('medical_record_treatments')->insert($row);

    expect(fn () => DB::table($table)->where('id', $row[$column])->delete())->toThrow(QueryException::class);
    expect(DB::table($table)->where('id', $row[$column])->exists())->toBeTrue();
})->with([
    'catatan medis' => ['medical_records', 'medical_record_id'],
    'tindakan' => ['treatments', 'treatment_id'],
    'akun pencatat' => ['users', 'recorded_by_user_id'],
]);
