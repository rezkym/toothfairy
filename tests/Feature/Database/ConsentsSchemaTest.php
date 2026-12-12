<?php

use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('AUTH-15: menyimpan kolom consents tanpa timestamps persis domains/01-auth-account/data.md §1', function () {
    $columns = collect(Schema::getColumns('consents'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'user_id' => ['bigint unsigned', false, null, false],
        'consent_text_id' => ['bigint unsigned', false, null, false],
        'accepted_at' => ['datetime', false, null, false],
        'ip_address' => ['varchar(45)', true, null, false],
    ]);
});

it('AUTH-15: consents memiliki unique akun dan teks serta kedua FK restrict', function () {
    $indexes = collect(Schema::getIndexes('consents'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('consents'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['user_id', 'consent_text_id'], 'unique' => true, 'primary' => false],
        ['columns' => ['consent_text_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['consent_text_id'], 'foreign_table' => 'consent_texts', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('AUTH-15: model menyimpan persetujuan tanpa timestamps dan melakukan cast waktu', function () {
    $user = User::factory()->create();
    $text = ConsentText::factory()->create();
    $consent = Consent::query()->create([
        'user_id' => $user->id, 'consent_text_id' => $text->id, 'accepted_at' => '2026-11-07 10:00:00',
    ])->refresh();

    expect($consent->usesTimestamps())->toBeFalse()
        ->and($consent->accepted_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($consent->accepted_at->format('Y-m-d H:i:s'))->toBe('2026-11-07 10:00:00')
        ->and($consent->ip_address)->toBeNull();
    $this->assertDatabaseHas('consents', ['id' => $consent->id, 'user_id' => $user->id, 'consent_text_id' => $text->id]);
});

it('AUTH-15: menyimpan alamat IPv4 dan IPv6', function (string $ipAddress) {
    $consent = Consent::factory()->create(['ip_address' => $ipAddress])->refresh();

    expect($consent->ip_address)->toBe($ipAddress);
    $this->assertDatabaseHas('consents', ['id' => $consent->id, 'ip_address' => $ipAddress]);
})->with(['192.0.2.1', '2001:db8::1']);

it('AUTH-15: menolak persetujuan ganda untuk akun dan versi teks yang sama', function () {
    $consent = Consent::factory()->create();

    expect(fn () => Consent::factory()->create(['user_id' => $consent->user_id, 'consent_text_id' => $consent->consent_text_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('AUTH-15, OPS-09: akun boleh menyetujui versi berbeda dan teks boleh disetujui akun lain', function () {
    $consent = Consent::factory()->create();
    Consent::factory()->create(['user_id' => $consent->user_id]);
    Consent::factory()->create(['consent_text_id' => $consent->consent_text_id]);

    $this->assertDatabaseCount('consents', 3);
});

it('03-data-model.md §1 dan domains/01-auth-account/data.md §1: menolak referensi persetujuan yang tidak ada', function (string $column, string $modelClass) {
    $parent = $modelClass::factory()->create();
    $parentId = $parent->getKey();
    $parent->delete();

    expect(fn () => Consent::factory()->create([$column => $parentId]))->toThrow(QueryException::class);
})->with([
    ['user_id', User::class],
    ['consent_text_id', ConsentText::class],
]);

it('03-data-model.md §1 dan domains/01-auth-account/data.md §1: menolak penghapusan akun atau teks yang masih dirujuk persetujuan', function (string $column, string $modelClass) {
    $parent = $modelClass::factory()->create();
    $consent = Consent::factory()->create([$column => $parent->getKey()]);

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('consents', ['id' => $consent->id, $column => $parent->getKey()]);
})->with([
    ['user_id', User::class],
    ['consent_text_id', ConsentText::class],
]);

it('AUTH-15, domains/01-auth-account/data.md §5: factory membuat persetujuan valid beserta akun dan teksnya', function () {
    $consents = Consent::factory()->count(2)->create();

    foreach ($consents as $consent) {
        expect($consent->refresh()->accepted_at)->toBeInstanceOf(CarbonImmutable::class);
        $this->assertDatabaseHas('users', ['id' => $consent->user_id]);
        $this->assertDatabaseHas('consent_texts', ['id' => $consent->consent_text_id]);
        $this->assertDatabaseHas('consents', ['id' => $consent->id]);
    }
});
