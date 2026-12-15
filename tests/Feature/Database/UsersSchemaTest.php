<?php

use App\Enums\AccountStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

it('DL-20, D-29, D-627: menyimpan kolom users persis 03-data-model.md §1 dan domains/01-auth-account/data.md §1', function () {
    $columns = collect(Schema::getColumns('users'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'name' => ['varchar(150)', false, null, false],
        'phone' => ['varchar(20)', false, null, false],
        'password' => ['varchar(255)', false, null, false],
        'must_change_password' => ['tinyint(1)', false, '0', false],
        'account_status' => ['varchar(20)', false, 'active', false],
        'is_primary_superadmin' => ['tinyint(1)', false, '0', false],
        'created_for_branch_id' => ['bigint unsigned', true, null, false],
        'last_login_at' => ['timestamp', true, null, false],
        'remember_token' => ['varchar(100)', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('DL-20, D-29, D-627: memberi primary key, unique phone, indeks dan FK restrict created_for_branch_id ke branches sesuai domains/01-auth-account/data.md §1', function () {
    $indexes = collect(Schema::getIndexes('users'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['phone'], 'unique' => true, 'primary' => false],
        ['columns' => ['created_for_branch_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $foreignKeys = collect(Schema::getForeignKeys('users'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();
    expect($foreignKeys)->toBe([
        ['columns' => ['created_for_branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ]);
});

it('DL-20: menolak nomor HP yang sama termasuk milik akun nonaktif', function () {
    User::factory()->create(['phone' => '6281234567890', 'account_status' => AccountStatus::Inactive]);

    expect(fn () => User::factory()->create(['phone' => '6281234567890']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('DL-20, AUTH-06: membuat akun dengan default status aktif dan password tersimpan sebagai hash', function () {
    $user = User::query()->create([
        'name' => 'Pasien Uji',
        'phone' => '6281234567890',
        'password' => 'password-uji',
    ])->refresh();

    expect($user->account_status)->toBe(AccountStatus::Active)
        ->and($user->must_change_password)->toBeFalse()
        ->and($user->last_login_at)->toBeNull()
        ->and(Hash::check('password-uji', $user->password))->toBeTrue()
        ->and($user->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($user->updated_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('DL-04: melakukan cast enum status akun, boolean, dan waktu login saat disimpan dan dibaca', function () {
    $lastLoginAt = CarbonImmutable::parse('2026-11-07 10:00:00', 'UTC');
    $user = User::query()->create([
        'name' => 'Petugas Uji',
        'phone' => '6281234567890',
        'password' => 'password-uji',
        'account_status' => AccountStatus::Inactive,
        'must_change_password' => true,
        'last_login_at' => $lastLoginAt,
    ])->refresh();

    expect($user->account_status)->toBe(AccountStatus::Inactive)
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->last_login_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($user->last_login_at->equalTo($lastLoginAt))->toBeTrue();
    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'account_status' => 'inactive',
        'must_change_password' => 1,
        'last_login_at' => '2026-11-07 10:00:00',
    ]);
});

it('DL-14, domains/01-auth-account/data.md §5: factory membuat akun valid dengan nomor HP unik dalam format 62', function () {
    $users = User::factory()->count(2)->create();

    expect($users->pluck('phone')->unique())->toHaveCount(2);
    foreach ($users as $user) {
        expect($user->phone)->toMatch('/^62\d{8,13}$/')
            ->and($user->refresh()->account_status)->toBe(AccountStatus::Active)
            ->and($user->must_change_password)->toBeFalse();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'phone' => $user->phone]);
    }
});

it('AUTH-06, domains/01-auth-account/data.md §5: state temporaryAccount mewajibkan penggantian password', function () {
    $user = User::factory()->temporaryAccount()->create()->refresh();

    expect($user->must_change_password)->toBeTrue()
        ->and($user->account_status)->toBe(AccountStatus::Active);
});
