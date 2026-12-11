<?php

use App\Models\ManualPasswordReset;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('AUTH-14, D-36: kolom manual_password_resets persis domains/01-auth-account/data.md §1', function () {
    $columns = collect(Schema::getColumns('manual_password_resets'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'user_id' => ['bigint unsigned', false, null, false],
        'issued_by_user_id' => ['bigint unsigned', false, null, false],
        'code_hash' => ['char(64)', false, null, false],
        'expires_at' => ['datetime', false, null, false],
        'attempt_count' => ['tinyint unsigned', false, '0', false],
        'used_at' => ['datetime', true, null, false],
        'revoked_at' => ['datetime', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('AUTH-14, D-36: indeks (user_id, used_at), code_hash dan FK restrict ke users persis domains/01-auth-account/data.md §1 dan 03-data-model.md §1', function () {
    $indexes = collect(Schema::getIndexes('manual_password_resets'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('manual_password_resets'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    // MySQL otomatis membuat indeks untuk FK yang tidak tercakup indeks lain: issued_by_user_id (user_id sudah di indeks komposit).
    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['user_id', 'used_at'], 'unique' => false, 'primary' => false],
        ['columns' => ['code_hash'], 'unique' => false, 'primary' => false],
        ['columns' => ['issued_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['issued_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('03-data-model.md §1: FK ManualPasswordReset menolak user yang tidak ada dan melindungi kedua user dari hapus', function () {
    $attributes = ManualPasswordReset::factory()->raw();
    $attributes['user_id'] = (int) DB::table('users')->max('id') + 1000;
    expect(fn () => ManualPasswordReset::query()->create($attributes))->toThrow(QueryException::class);

    $attributes = ManualPasswordReset::factory()->raw();
    $attributes['issued_by_user_id'] = (int) DB::table('users')->max('id') + 1000;
    expect(fn () => ManualPasswordReset::query()->create($attributes))->toThrow(QueryException::class);

    $reset = ManualPasswordReset::factory()->create();
    expect(fn () => $reset->user()->sole()->delete())->toThrow(QueryException::class)
        ->and(fn () => $reset->issuer()->sole()->delete())->toThrow(QueryException::class);
    $this->assertModelExists($reset);
});

it('AUTH-14, D-36: factory valid (kode aktif, 15 menit), cast tanggal, hash tersembunyi, relasi', function () {
    $reset = ManualPasswordReset::factory()->create()->refresh();

    expect($reset->user()->sole())->toBeInstanceOf(User::class)
        ->and($reset->issuer()->sole())->toBeInstanceOf(User::class)
        ->and($reset->code_hash)->toHaveLength(64)
        ->and($reset->attempt_count)->toBe(0)
        ->and($reset->expires_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($reset->used_at)->toBeNull()->and($reset->revoked_at)->toBeNull()
        ->and($reset->expires_at->diffInMinutes($reset->created_at, true))->toBeGreaterThan(14)->toBeLessThan(16)
        ->and($reset->toArray())->not->toHaveKey('code_hash');

    $now = CarbonImmutable::parse('2026-12-01 10:00:00');
    $reset->update(['used_at' => $now, 'revoked_at' => $now]);
    expect($reset->refresh()->used_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($reset->revoked_at->format('Y-m-d H:i:s'))->toBe('2026-12-01 10:00:00');
});
