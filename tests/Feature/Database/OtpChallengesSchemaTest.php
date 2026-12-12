<?php

use App\Enums\OtpStatus;
use App\Models\OtpChallenge;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

it('AUTH-11: kolom otp_challenges persis domains/01-auth-account/data.md §1', function () {
    $columns = collect(Schema::getColumns('otp_challenges'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'user_id' => ['bigint unsigned', false, null, false],
        'phone' => ['varchar(20)', false, null, false],
        'otp_hash' => ['varchar(255)', false, null, false],
        'expires_at' => ['datetime', false, null, false],
        'attempt_count' => ['tinyint unsigned', false, '0', false],
        'status' => ['varchar(20)', false, 'pending', false],
        'verified_at' => ['datetime', true, null, false],
        'reset_token_hash' => ['char(64)', true, null, false],
        'reset_token_expires_at' => ['datetime', true, null, false],
        'used_at' => ['datetime', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('AUTH-11: indeks dan FK restrict otp_challenges persis domains/01-auth-account/data.md §1 dan 03-data-model.md §1', function () {
    $indexes = collect(Schema::getIndexes('otp_challenges'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('otp_challenges'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['phone', 'created_at'], 'unique' => false, 'primary' => false],
        ['columns' => ['reset_token_hash'], 'unique' => false, 'primary' => false],
        ['columns' => ['user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    expect($foreignKeys)->toEqual([
        ['columns' => ['user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ]);
});

it('03-data-model.md §1: FK OtpChallenge menolak user yang tidak ada dan melindungi user', function () {
    $attributes = OtpChallenge::factory()->raw();
    $attributes['user_id'] = (int) DB::table('users')->max('id') + 1;
    expect(fn () => OtpChallenge::query()->create($attributes))->toThrow(QueryException::class);

    $challenge = OtpChallenge::factory()->create();
    expect(fn () => $challenge->user()->sole()->delete())->toThrow(QueryException::class);
    $this->assertModelExists($challenge);
});

it('AUTH-11, DL-28: factory valid, default pending, cast, dan hash tersembunyi', function () {
    $challenge = OtpChallenge::factory()->create()->refresh();

    expect($challenge->user()->sole())->toBeInstanceOf(User::class)
        ->and($challenge->phone)->toBe($challenge->user->phone)
        ->and($challenge->status)->toBe(OtpStatus::Pending)
        ->and($challenge->attempt_count)->toBe(0)
        ->and($challenge->expires_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($challenge->verified_at)->toBeNull()->and($challenge->reset_token_hash)->toBeNull()
        ->and($challenge->reset_token_expires_at)->toBeNull()->and($challenge->used_at)->toBeNull()
        ->and(Hash::check('123456', $challenge->otp_hash))->toBeTrue()
        ->and($challenge->otp_hash)->not->toBe('123456')
        ->and($challenge->expires_at->diffInMinutes($challenge->created_at, true))->toBeGreaterThan(4)->toBeLessThan(6)
        ->and($challenge->toArray())->not->toHaveKeys(['otp_hash', 'reset_token_hash']);

    $now = CarbonImmutable::parse('2026-12-01 10:00:00');
    foreach (OtpStatus::cases() as $status) {
        $challenge->update([
            'status' => $status, 'verified_at' => $now, 'reset_token_hash' => str_repeat('a', 64),
            'reset_token_expires_at' => $now, 'used_at' => $now,
        ]);
        expect($challenge->refresh()->status)->toBe($status)
            ->and($challenge->verified_at)->toBeInstanceOf(CarbonImmutable::class)
            ->and($challenge->reset_token_expires_at)->toBeInstanceOf(CarbonImmutable::class)
            ->and($challenge->used_at->format('Y-m-d H:i:s'))->toBe('2026-12-01 10:00:00');
    }
});
