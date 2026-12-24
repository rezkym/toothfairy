<?php

use App\Models\Visit;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('PK-40: kolom periodontal_tooth_versions persis domains/07-odontogram/data.md §1.5', function () {
    $columns = collect(Schema::getColumns('periodontal_tooth_versions'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'visit_id' => ['bigint unsigned', false, null, false],
        'tooth_number' => ['tinyint unsigned', false, null, false],
        'version' => ['int unsigned', false, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('PK-40: satu baris per gigi per kunjungan dan FK kunjungan restrict', function () {
    $indexes = collect(Schema::getIndexes('periodontal_tooth_versions'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('periodontal_tooth_versions'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['visit_id', 'tooth_number'], 'unique' => true, 'primary' => false],
    ], $indexes);
    expect($foreignKeys)->toBe([['columns' => ['visit_id'], 'foreign_table' => 'visits', 'foreign_columns' => ['id'], 'on_delete' => 'restrict']]);

    $row = ['visit_id' => Visit::factory()->create()->id, 'tooth_number' => 16, 'version' => 1];
    DB::table('periodontal_tooth_versions')->insert($row);
    expect(fn () => DB::table('periodontal_tooth_versions')->insert($row))->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => DB::table('visits')->where('id', $row['visit_id'])->delete())->toThrow(QueryException::class);
});
