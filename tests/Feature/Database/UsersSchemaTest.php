<?php

use App\Enums\AccountStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

it('DL-20, D-34: menyimpan kolom users persis schema §1 dan §3.1 selama transisi email', function () {
    $columns = collect(Schema::getColumns('users'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'name' => ['varchar(150)', false, null, false],
        'email' => ['varchar(255)', true, null, false],
        'phone' => ['varchar(20)', false, null, false],
        'password' => ['varchar(255)', false, null, false],
        'must_change_password' => ['tinyint(1)', false, '0', false],
        'account_status' => ['varchar(20)', false, 'active', false],
        'last_login_at' => ['timestamp', true, null, false],
        'remember_token' => ['varchar(100)', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('DL-20, D-29: memberi primary key dan unique phone tanpa menghapus unique email kit', function () {
    $indexes = collect(Schema::getIndexes('users'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['phone'], 'unique' => true, 'primary' => false],
        ['columns' => ['email'], 'unique' => true, 'primary' => false],
    ], $indexes);
    expect(Schema::getForeignKeys('users'))->toBe([]);
});

it('DL-20: menolak nomor HP yang sama termasuk milik akun nonaktif', function () {
    User::factory()->create(['phone' => '6281234567890', 'account_status' => AccountStatus::Inactive]);

    expect(fn () => User::factory()->create(['phone' => '6281234567890']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('D-34, AUTH-06: membuat akun tanpa email dengan default status aktif dan password tersimpan sebagai hash', function () {
    $user = User::query()->create([
        'name' => 'Pasien Uji',
        'phone' => '6281234567890',
        'password' => 'password-uji',
    ])->refresh();

    expect($user->email)->toBeNull()
        ->and($user->account_status)->toBe(AccountStatus::Active)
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

it('DL-14, 08 §2.3: factory membuat akun valid dengan nomor HP unik dalam format 62', function () {
    $users = User::factory()->count(2)->create();

    expect($users->pluck('phone')->unique())->toHaveCount(2);
    foreach ($users as $user) {
        expect($user->phone)->toMatch('/^62\d{8,13}$/')
            ->and($user->refresh()->account_status)->toBe(AccountStatus::Active)
            ->and($user->must_change_password)->toBeFalse();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'phone' => $user->phone]);
    }
});

it('AUTH-06, 08 §2.3: state temporaryAccount mewajibkan penggantian password', function () {
    $user = User::factory()->temporaryAccount()->create()->refresh();

    expect($user->must_change_password)->toBeTrue()
        ->and($user->account_status)->toBe(AccountStatus::Active);
});
