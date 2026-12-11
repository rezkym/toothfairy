<?php

use App\Models\ToothCondition;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('ODONTO-02: kolom tooth_conditions persis domains/07-odontogram/data.md §1.1 dan 03-data-model.md §1', function () {
    $columns = collect(Schema::getColumns('tooth_conditions'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'code' => ['varchar(40)', false, null, false],
        'label' => ['varchar(100)', false, null, false],
        'symbol' => ['varchar(10)', true, null, false],
        'color' => ['varchar(20)', true, null, false],
        'sort_order' => ['smallint unsigned', false, '0', false],
        'is_active' => ['tinyint(1)', false, '1', false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('ODONTO-02: indeks dan FK restrict tooth_conditions persis domains/07-odontogram/data.md §1.1', function () {
    $indexes = collect(Schema::getIndexes('tooth_conditions'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('tooth_conditions'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['code'], 'unique' => true, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
    ], $foreignKeys);
});

it('ODONTO-02, D-12, D-164: factory valid dan default database tanpa simbol atau warna rekaan', function () {
    $condition = ToothCondition::factory()->create()->refresh();
    expect($condition->code)->toBeString()
        ->and(strlen($condition->code))->toBeLessThanOrEqual(40)
        ->and($condition->label)->toBeString()
        ->and(mb_strlen($condition->label))->toBeLessThanOrEqual(100)
        ->and($condition->symbol)->toBeNull()->and($condition->color)->toBeNull()
        ->and($condition->sort_order)->toBe(0)->and($condition->is_active)->toBeTrue();
    $defaultCondition = ToothCondition::query()->create(['code' => 'default_test', 'label' => 'Kondisi fiktif'])->refresh();
    expect($defaultCondition->sort_order)->toBe(0)->and($defaultCondition->is_active)->toBeTrue();
    $condition->update(['is_active' => false, 'sort_order' => 3]);
    expect($condition->refresh()->is_active)->toBeFalse()->and($condition->sort_order)->toBe(3);
});

it('ODONTO-02: code kondisi unik', function () {
    $condition = ToothCondition::factory()->create();
    expect(fn () => ToothCondition::factory()->create(['code' => $condition->code]))
        ->toThrow(UniqueConstraintViolationException::class);
});
