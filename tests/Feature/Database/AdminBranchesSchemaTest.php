<?php

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Tabel penghubung Admin–cabang (MT-T10.1-02). Harapan dari D-244 butir 1 dan D-242 butir 1: kolom, unik pasangan,
| FK restrict, tanpa is_active dan tanpa model penghubung; 03-data-model.md §1 (FK ke users berperan = <peran>_user_id).
*/

it('D-244 (1): admin_branches memuat kolom persis id, admin_user_id, branch_id, timestamps', function () {
    $columns = collect(Schema::getColumns('admin_branches'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'admin_user_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('D-244 (1): admin_branches unik per pasangan Admin–cabang dan FK restrict ke users dan branches', function () {
    $indexes = collect(Schema::getIndexes('admin_branches'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('admin_branches'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['admin_user_id', 'branch_id'], 'unique' => true, 'primary' => false],
        ['columns' => ['branch_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['admin_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('D-244 (1): pasangan ganda ditolak database', function () {
    $admin = User::factory()->create();
    $branch = Branch::factory()->create();
    DB::table('admin_branches')->insert(['admin_user_id' => $admin->id, 'branch_id' => $branch->id]);

    expect(fn () => DB::table('admin_branches')->insert(['admin_user_id' => $admin->id, 'branch_id' => $branch->id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('D-244 (1), 03-data-model.md §1: akun atau cabang yang masih terhubung tidak bisa dihapus (restrict)', function () {
    $admin = User::factory()->create();
    $branch = Branch::factory()->create();
    DB::table('admin_branches')->insert(['admin_user_id' => $admin->id, 'branch_id' => $branch->id]);

    expect(fn () => DB::table('users')->where('id', $admin->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('branches')->where('id', $branch->id)->delete())->toThrow(QueryException::class);
});

it('D-244 (1): tidak ada kolom is_active dan melepas kaitan = menghapus baris penghubung', function () {
    expect(Schema::hasColumn('admin_branches', 'is_active'))->toBeFalse();

    $admin = User::factory()->create();
    $branch = Branch::factory()->create();
    DB::table('admin_branches')->insert(['admin_user_id' => $admin->id, 'branch_id' => $branch->id]);
    DB::table('admin_branches')->where('admin_user_id', $admin->id)->delete();

    $this->assertDatabaseMissing('admin_branches', ['admin_user_id' => $admin->id]);
});
