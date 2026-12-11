<?php

use App\Enums\MedicalRecordField;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('MED-08: kolom medical_record_visibilities persis domains/06-clinical-records/data.md §1.3', function () {
    $columns = collect(Schema::getColumns('medical_record_visibilities'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'medical_record_id' => ['bigint unsigned', false, null, false],
        'field_key' => ['varchar(30)', false, null, false],
        'is_visible_to_patient' => ['tinyint(1)', false, null, false],
        'changed_by_user_id' => ['bigint unsigned', false, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('MED-08: unique catatan field dan FK restrict sesuai 03-data-model.md §1 dan domains/06-clinical-records/data.md §1.3', function () {
    $indexes = collect(Schema::getIndexes('medical_record_visibilities'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('medical_record_visibilities'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['medical_record_id', 'field_key'], 'unique' => true, 'primary' => false],
        ['columns' => ['changed_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['medical_record_id'], 'foreign_table' => 'medical_records', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['changed_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('D-163, MED-08: factory visibilitas valid dengan diagnosis tersembunyi dan pengubah tanpa role', function () {
    $visibility = MedicalRecordVisibility::factory()->create()->refresh();
    $changer = $visibility->changedByUser()->sole();

    expect($visibility->medicalRecord()->sole())->toBeInstanceOf(MedicalRecord::class)
        ->and($changer)->toBeInstanceOf(User::class)
        ->and($changer->roles()->count())->toBe(0)
        ->and($visibility->field_key)->toBe(MedicalRecordField::Diagnosis)
        ->and($visibility->is_visible_to_patient)->toBeFalse();
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
});

it('MED-08, domains/06-clinical-records/spec.md §6: cast field enum dan kedua nilai boolean tersimpan', function () {
    $visibility = MedicalRecordVisibility::factory()->create([
        'field_key' => MedicalRecordField::Summary, 'is_visible_to_patient' => true,
    ])->refresh();

    expect($visibility->field_key)->toBe(MedicalRecordField::Summary)
        ->and($visibility->is_visible_to_patient)->toBeTrue();
    $this->assertDatabaseHas('medical_record_visibilities', ['id' => $visibility->id, 'field_key' => 'summary', 'is_visible_to_patient' => 1]);

    $visibility->update(['field_key' => MedicalRecordField::Odontogram, 'is_visible_to_patient' => false]);
    expect($visibility->refresh()->field_key)->toBe(MedicalRecordField::Odontogram)
        ->and($visibility->is_visible_to_patient)->toBeFalse();
});

it('MED-08: field sama boleh di catatan berbeda dan field berbeda boleh di catatan sama', function () {
    $visibility = MedicalRecordVisibility::factory()->create();
    MedicalRecordVisibility::factory()->create(['field_key' => $visibility->field_key]);
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $visibility->medical_record_id, 'field_key' => MedicalRecordField::Summary]);

    $this->assertDatabaseCount('medical_record_visibilities', 3);
});

it('MED-08: pasangan catatan dan field tidak boleh ganda', function () {
    $visibility = MedicalRecordVisibility::factory()->create();

    expect(fn () => MedicalRecordVisibility::factory()->create([
        'medical_record_id' => $visibility->medical_record_id, 'field_key' => $visibility->field_key,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('MED-08: field boolean dan pengubah wajib diisi', function (string $column) {
    expect(fn () => MedicalRecordVisibility::factory()->create([$column => null]))->toThrow(QueryException::class);
})->with(['field_key', 'is_visible_to_patient', 'changed_by_user_id']);

it('MED-08, 03-data-model.md §1: FK visibilitas menolak referensi yang tidak ada', function (string $column, string $table) {
    $attributes = MedicalRecordVisibility::factory()->raw();
    $attributes[$column] = (int) DB::table($table)->max('id') + 1;

    expect(fn () => MedicalRecordVisibility::query()->create($attributes))->toThrow(QueryException::class);
})->with([['medical_record_id', 'medical_records'], ['changed_by_user_id', 'users']]);

it('MED-08, 03-data-model.md §1: FK visibilitas melindungi induknya', function (string $relation) {
    $visibility = MedicalRecordVisibility::factory()->create();
    $parent = $visibility->{$relation}()->sole();

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('medical_record_visibilities', ['id' => $visibility->id]);
})->with(['medicalRecord', 'changedByUser']);
