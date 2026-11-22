<?php

use App\Enums\PeriodontalSite;
use App\Models\PeriodontalMeasurement;
use Illuminate\Support\Facades\Schema;

it('D-253: menyimpan ukuran periodontal dengan tipe, null, dan bawaan yang disetujui', function () {
    $columns = collect(Schema::getColumns('periodontal_measurements'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null],
        'visit_id' => ['bigint unsigned', false, null],
        'patient_id' => ['bigint unsigned', false, null],
        'tooth_number' => ['tinyint unsigned', false, null],
        'site' => ['varchar(20)', false, null],
        'probing_depth_mm' => ['tinyint unsigned', true, null],
        'recession_mm' => ['tinyint', true, null],
        'bleeding' => ['tinyint(1)', false, '0'],
        'plaque' => ['tinyint(1)', false, '0'],
        'pus' => ['tinyint(1)', false, '0'],
        'tartar' => ['tinyint(1)', false, '0'],
        'recorded_by_user_id' => ['bigint unsigned', false, null],
        'superseded_at' => ['datetime', true, null],
        'created_at' => ['timestamp', true, null],
        'updated_at' => ['timestamp', true, null],
    ]);
});

it('D-253: menyediakan indeks kunjungan aktif dan riwayat per gigi pasien', function () {
    expect(Schema::hasIndex('periodontal_measurements', ['visit_id', 'superseded_at']))->toBeTrue()
        ->and(Schema::hasIndex('periodontal_measurements', ['patient_id', 'tooth_number']))->toBeTrue();
});

it('D-253: membatasi preferensi jenis gigi ke satu baris per pasien dan mengizinkan otomatis', function () {
    $columns = collect(Schema::getColumns('patient_dentition_preferences'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false],
        'patient_id' => ['bigint unsigned', false],
        'dentition' => ['varchar(10)', true],
        'set_by_user_id' => ['bigint unsigned', false],
        'created_at' => ['timestamp', true],
        'updated_at' => ['timestamp', true],
    ])->and(Schema::hasIndex('patient_dentition_preferences', ['patient_id'], 'unique'))->toBeTrue();
});

it('D-253: setiap kunci asing menolak penghapusan baris induk', function (string $table, array $references) {
    $foreignKeys = collect(Schema::getForeignKeys($table))->mapWithKeys(fn (array $foreignKey): array => [
        $foreignKey['columns'][0] => [$foreignKey['foreign_table'], $foreignKey['foreign_columns'], $foreignKey['on_delete']],
    ])->all();

    expect($foreignKeys)->toEqual($references);
})->with([
    ['periodontal_measurements', [
        'visit_id' => ['visits', ['id'], 'restrict'],
        'patient_id' => ['patients', ['id'], 'restrict'],
        'recorded_by_user_id' => ['users', ['id'], 'restrict'],
    ]],
    ['patient_dentition_preferences', [
        'patient_id' => ['patients', ['id'], 'restrict'],
        'set_by_user_id' => ['users', ['id'], 'restrict'],
    ]],
]);

it('D-253: relasi kunjungan memuat ukuran aktif dengan situs dan flag bertipe', function () {
    $measurement = PeriodontalMeasurement::factory()->create(['site' => 'mid_buccal', 'bleeding' => true]);
    PeriodontalMeasurement::factory()->superseded()->create(['visit_id' => $measurement->visit_id, 'tooth_number' => $measurement->tooth_number]);

    $active = $measurement->visit()->firstOrFail()->periodontalMeasurements()->sole();

    expect($active->id)->toBe($measurement->id)
        ->and($active->patient_id)->toBe($active->visit()->firstOrFail()->patient_id)
        ->and($active->site)->toBe(PeriodontalSite::MidBuccal)
        ->and($active->bleeding)->toBeTrue();
});
