<?php

use App\Enums\ToothSurface;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\User;
use App\Support\FdiTooth;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('ODONTO-03..05: kolom odontogram_entries persis domains/07-odontogram/data.md §1.2 dan 03-data-model.md §1', function () {
    $columns = collect(Schema::getColumns('odontogram_entries'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'visit_id' => ['bigint unsigned', false, null, false],
        'patient_id' => ['bigint unsigned', false, null, false],
        'tooth_number' => ['tinyint unsigned', false, null, false],
        'surface' => ['varchar(20)', true, null, false],
        'tooth_condition_id' => ['bigint unsigned', false, null, false],
        'note' => ['varchar(255)', true, null, false],
        'recorded_by_user_id' => ['bigint unsigned', false, null, false],
        'superseded_at' => ['datetime', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('ODONTO-03..05: indeks dan FK restrict odontogram_entries persis domains/07-odontogram/data.md §1.2', function () {
    $indexes = collect(Schema::getIndexes('odontogram_entries'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('odontogram_entries'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['visit_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['visit_id', 'superseded_at'], 'unique' => false, 'primary' => false],
        ['columns' => ['patient_id', 'tooth_number'], 'unique' => false, 'primary' => false],
        ['columns' => ['tooth_condition_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['recorded_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['visit_id'], 'foreign_table' => 'visits', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['patient_id'], 'foreign_table' => 'patients', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['tooth_condition_id'], 'foreign_table' => 'tooth_conditions', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['recorded_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('03-data-model.md §1: FK OdontogramEntry menolak referensi yang tidak ada', function (string $column, string $table) {
    $attributes = OdontogramEntry::factory()->raw();
    $attributes[$column] = (int) DB::table($table)->max('id') + 1;

    expect(fn () => OdontogramEntry::query()->create($attributes))->toThrow(QueryException::class);
})->with([['visit_id', 'visits'], ['patient_id', 'patients'], ['tooth_condition_id', 'tooth_conditions'], ['recorded_by_user_id', 'users']]);

it('ODONTO-03..05, D-164: factory mengikuti pasien kunjungan dan nomor FDI valid, surface nullable', function () {
    $entry = OdontogramEntry::factory()->create()->refresh();
    expect($entry->patient_id)->toBe($entry->visit()->sole()->patient_id)
        ->and($entry->patient()->sole())->toBeInstanceOf(Patient::class)
        ->and($entry->toothCondition()->sole())->toBeInstanceOf(ToothCondition::class)
        ->and($entry->recordedByUser()->sole())->toBeInstanceOf(User::class)
        ->and(FdiTooth::isValid($entry->tooth_number))->toBeTrue()
        ->and($entry->surface)->toBeNull()->and($entry->note)->toBeNull();
    foreach (ToothSurface::cases() as $surface) {
        $entry->update(['surface' => $surface, 'note' => 'Catatan gigi fiktif']);
        expect($entry->refresh()->surface)->toBe($surface)->and($entry->note)->toBe('Catatan gigi fiktif');
    }
    $entry->update(['surface' => null]);
    expect($entry->refresh()->surface)->toBeNull();
});

it('03-data-model.md §1: FK OdontogramEntry melindungi induknya', function (string $relation) {
    $record = OdontogramEntry::factory()->create();
    $parent = $record->{$relation}()->sole();
    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertModelExists($record);
})->with(['visit', 'patient', 'toothCondition', 'recordedByUser']);

it('D-179: superseded_at kosong secara bawaan (aktif), bisa diisi, dan factory superseded() mengisinya', function () {
    $entry = OdontogramEntry::factory()->create()->refresh();
    expect($entry->superseded_at)->toBeNull();
    $moment = now('UTC')->startOfSecond();
    $superseded = OdontogramEntry::factory()->superseded($moment)->create()->refresh();
    expect($superseded->superseded_at->equalTo($moment))->toBeTrue()
        ->and(OdontogramEntry::query()->active()->pluck('id')->all())->toBe([$entry->id]);
});
