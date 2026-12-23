<?php

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('MED-01: kolom visits persis domains/06-clinical-records/data.md §1.1', function () {
    $columns = collect(Schema::getColumns('visits'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'appointment_id' => ['bigint unsigned', false, null, false],
        'patient_id' => ['bigint unsigned', false, null, false],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'started_at' => ['datetime', false, null, false],
        'finished_at' => ['datetime', true, null, false],
        'odontogram_version' => ['int unsigned', false, '0', false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('MED-01: unique appointment_id, indeks pasien dan dokter, FK restrict sesuai 03-data-model.md §1 dan domains/06-clinical-records/data.md §1.1', function () {
    $indexes = collect(Schema::getIndexes('visits'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('visits'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['appointment_id'], 'unique' => true, 'primary' => false],
        ['columns' => ['patient_id', 'started_at'], 'unique' => false, 'primary' => false],
        ['columns' => ['doctor_id', 'started_at'], 'unique' => false, 'primary' => false],
        ['columns' => ['branch_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['appointment_id'], 'foreign_table' => 'appointments', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['patient_id'], 'foreign_table' => 'patients', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('domains/06-clinical-records/data.md §1.1: finished_at null saat kunjungan dimulai, waktu tersimpan UTC immutable', function () {
    $visit = Visit::factory()->create()->refresh();

    expect($visit->finished_at)->toBeNull()
        ->and($visit->started_at)->toBeInstanceOf(CarbonImmutable::class);

    $finishedAt = CarbonImmutable::parse('2026-11-12 03:30:00', 'UTC');
    $visit->update(['finished_at' => $finishedAt]);

    expect($visit->refresh()->finished_at)->toEqual($finishedAt);
});

it('domains/06-clinical-records/data.md §1.1: factory membuat kunjungan valid dengan pasien dokter cabang disalin dari pendaftaran', function () {
    $visit = Visit::factory()->create()->refresh();
    $appointment = $visit->appointment()->sole();

    expect($visit->patient_id)->toBe($appointment->patient_id)
        ->and($visit->doctor_id)->toBe($appointment->session->doctor_id)
        ->and($visit->branch_id)->toBe($appointment->session->branch_id)
        ->and($visit->patient()->sole())->toBeInstanceOf(Patient::class)
        ->and($visit->doctor()->sole())->toBeInstanceOf(Doctor::class)
        ->and($visit->branch()->sole())->toBeInstanceOf(Branch::class);
});

it('domains/06-clinical-records/data.md §1.1: satu pendaftaran maksimal satu kunjungan', function () {
    $visit = Visit::factory()->create();

    expect(fn () => Visit::factory()->create(['appointment_id' => $visit->appointment_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('03-data-model.md §1 dan domains/06-clinical-records/data.md §1.1: FK kunjungan menolak referensi yang tidak ada', function (string $column, string $table) {
    $attributes = Visit::factory()->raw();
    $attributes[$column] = (int) DB::table($table)->max('id') + 1;

    expect(fn () => Visit::query()->create($attributes))->toThrow(QueryException::class);
})->with([['appointment_id', 'appointments'], ['patient_id', 'patients'], ['doctor_id', 'doctors'], ['branch_id', 'branches']]);

it('03-data-model.md §1 dan domains/06-clinical-records/data.md §1.1: FK kunjungan melindungi induk (tanpa hard delete data medis)', function (string $column, string $model) {
    $visit = Visit::factory()->create();
    $parent = $model::query()->findOrFail($visit->{$column});

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('visits', ['id' => $visit->id]);
})->with([['appointment_id', Appointment::class], ['patient_id', Patient::class], ['doctor_id', Doctor::class], ['branch_id', Branch::class]]);
