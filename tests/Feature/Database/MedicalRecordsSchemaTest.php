<?php

use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('MED-02, DL-13: kolom medical_records persis domains/06-clinical-records/data.md §1.2', function () {
    $columns = collect(Schema::getColumns('medical_records'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'visit_id' => ['bigint unsigned', false, null, false],
        'complaint' => ['text', true, null, false],
        'findings' => ['text', true, null, false],
        'diagnosis' => ['text', true, null, false],
        'treatment' => ['text', true, null, false],
        'medication' => ['text', true, null, false],
        'summary' => ['text', true, null, false],
        'recommendation' => ['text', true, null, false],
        'internal_note' => ['text', true, null, false],
        'version' => ['int unsigned', false, '1', false],
        'updated_by_user_id' => ['bigint unsigned', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('MED-01: unique visit_id dan FK restrict sesuai 03-data-model.md §1 dan domains/06-clinical-records/data.md §1.2', function () {
    $indexes = collect(Schema::getIndexes('medical_records'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('medical_records'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['visit_id'], 'unique' => true, 'primary' => false],
        ['columns' => ['updated_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['visit_id'], 'foreign_table' => 'visits', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['updated_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('MED-02: field klinis opsional dan version integer satu dari default database', function () {
    $record = MedicalRecord::query()->create(['visit_id' => Visit::factory()->create()->id])->refresh();

    expect($record->version)->toBe(1)
        ->and($record->updated_by_user_id)->toBeNull()
        ->and($record->updatedByUser()->first())->toBeNull();
    foreach (['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note'] as $field) {
        expect($record->{$field})->toBeNull();
    }

    $record->update([
        'complaint' => 'Keluhan fiktif', 'findings' => 'Hasil pemeriksaan fiktif', 'diagnosis' => 'Diagnosis fiktif',
        'treatment' => 'Tindakan fiktif', 'medication' => 'Obat fiktif', 'summary' => 'Ringkasan fiktif',
        'recommendation' => 'Rekomendasi fiktif', 'internal_note' => 'Catatan internal fiktif',
        'version' => 2, 'updated_by_user_id' => User::factory()->create()->id,
    ]);

    expect($record->refresh()->only(['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note', 'version']))->toBe([
        'complaint' => 'Keluhan fiktif', 'findings' => 'Hasil pemeriksaan fiktif', 'diagnosis' => 'Diagnosis fiktif',
        'treatment' => 'Tindakan fiktif', 'medication' => 'Obat fiktif', 'summary' => 'Ringkasan fiktif',
        'recommendation' => 'Rekomendasi fiktif', 'internal_note' => 'Catatan internal fiktif', 'version' => 2,
    ])->and($record->updatedByUser()->sole())->toBeInstanceOf(User::class);
});

it('D-163, DL-26: factory membuat catatan valid tanpa pengaturan visibilitas otomatis', function () {
    $record = MedicalRecord::factory()->create()->refresh();

    expect($record->visit()->sole())->toBeInstanceOf(Visit::class)
        ->and($record->version)->toBe(1)
        ->and($record->updated_by_user_id)->toBeNull()
        ->and($record->visibilities()->count())->toBe(0);
    foreach (['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note'] as $field) {
        expect($record->{$field})->toBeNull();
    }

    $visibility = MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id]);
    expect($record->visibilities()->sole()->is($visibility))->toBeTrue();
});

it('MED-01: satu kunjungan maksimal satu catatan medis', function () {
    $record = MedicalRecord::factory()->create();

    expect(fn () => MedicalRecord::factory()->create(['visit_id' => $record->visit_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('MED-01, 03-data-model.md §1: FK catatan menolak referensi yang tidak ada', function (string $column, string $table) {
    $attributes = MedicalRecord::factory()->raw();
    $attributes[$column] = (int) DB::table($table)->max('id') + 1;

    expect(fn () => MedicalRecord::query()->create($attributes))->toThrow(QueryException::class);
})->with([['visit_id', 'visits'], ['updated_by_user_id', 'users']]);

it('MED-01, 03-data-model.md §1: FK catatan melindungi induknya', function (string $relation) {
    $record = MedicalRecord::factory()->create(['updated_by_user_id' => User::factory()->create()->id]);
    $parent = $record->{$relation}()->sole();

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('medical_records', ['id' => $record->id]);
})->with(['visit', 'updatedByUser']);
