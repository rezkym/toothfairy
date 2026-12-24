<?php

use App\Enums\FollowUpStatus;
use App\Models\Doctor;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('MED-07: kolom follow_ups persis domains/06-clinical-records/data.md §1.7 dan 03-data-model.md §1', function () {
    $columns = collect(Schema::getColumns('follow_ups'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'patient_id' => ['bigint unsigned', false, null, false],
        'visit_id' => ['bigint unsigned', false, null, false],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'due_on' => ['date', true, null, false],
        'note' => ['text', true, null, false],
        'status' => ['varchar(20)', false, 'scheduled', false],
        'created_by_user_id' => ['bigint unsigned', false, null, false],
        'version' => ['int unsigned', false, '1', false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('MED-07: indeks dan FK restrict follow_ups persis domains/06-clinical-records/data.md §1.7', function () {
    $indexes = collect(Schema::getIndexes('follow_ups'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('follow_ups'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['patient_id', 'status', 'due_on'], 'unique' => false, 'primary' => false],
        ['columns' => ['visit_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['doctor_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['created_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['patient_id'], 'foreign_table' => 'patients', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['visit_id'], 'foreign_table' => 'visits', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['created_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('03-data-model.md §1: FK FollowUp menolak referensi yang tidak ada', function (string $column, string $table) {
    $attributes = FollowUp::factory()->raw();
    $attributes[$column] = (int) DB::table($table)->max('id') + 1;

    expect(fn () => FollowUp::query()->create($attributes))->toThrow(QueryException::class);
})->with([['patient_id', 'patients'], ['visit_id', 'visits'], ['doctor_id', 'doctors'], ['created_by_user_id', 'users']]);

it('MED-07, D-164: factory mengikuti kunjungan, default scheduled dan tanggal kontrol opsional', function () {
    $followUp = FollowUp::factory()->create()->refresh();
    $visit = $followUp->visit()->sole();
    expect($followUp->patient_id)->toBe($visit->patient_id)
        ->and($followUp->doctor_id)->toBe($visit->doctor_id)
        ->and($followUp->patient()->sole())->toBeInstanceOf(Patient::class)
        ->and($followUp->doctor()->sole())->toBeInstanceOf(Doctor::class)
        ->and($followUp->createdByUser()->sole())->toBeInstanceOf(User::class)
        ->and($followUp->due_on)->toBeNull()->and($followUp->note)->toBeNull();
    $attributes = $followUp->getAttributes();
    unset($attributes['id'], $attributes['created_at'], $attributes['updated_at'], $attributes['status']);
    expect(FollowUp::query()->create($attributes)->refresh()->status)->toBe(FollowUpStatus::Scheduled);
    foreach (FollowUpStatus::cases() as $status) {
        $followUp->update(['status' => $status, 'due_on' => '2026-12-01', 'note' => 'Kontrol fiktif']);
        expect($followUp->refresh()->status)->toBe($status)
            ->and($followUp->due_on)->toBeInstanceOf(CarbonImmutable::class)
            ->and($followUp->due_on->format('Y-m-d'))->toBe('2026-12-01');
    }
});

it('03-data-model.md §1: FK FollowUp melindungi induknya', function (string $relation) {
    $record = FollowUp::factory()->create();
    $parent = $record->{$relation}()->sole();
    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertModelExists($record);
})->with(['patient', 'visit', 'doctor', 'createdByUser']);
