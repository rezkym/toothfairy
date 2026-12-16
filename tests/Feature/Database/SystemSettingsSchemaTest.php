<?php

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('OPS-07: menyimpan kolom system_settings persis domains/11-admin-settings/data.md §A. Keadaan sekarang: `system_settings`', function () {
    $columns = collect(Schema::getColumns('system_settings'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'key' => ['varchar(100)', false, null, false],
        'value' => ['json', false, null, false],
        'updated_by_user_id' => ['bigint unsigned', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('OPS-07: system_settings memiliki primary key string dan FK pengubah restrict', function () {
    $indexes = collect(Schema::getIndexes('system_settings'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('system_settings'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['key'], 'unique' => true, 'primary' => true],
        ['columns' => ['updated_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    expect($foreignKeys)->toBe([
        ['columns' => ['updated_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ]);
});

it('OPS-07, D-52: mencari dan memperbarui setting lewat primary key string tanpa cast enum', function () {
    $key = SystemSettingKey::HelpContactPhone->value;
    $setting = SystemSetting::query()->create(['key' => $key, 'value' => '0751111111']);
    $setting->update(['value' => '0751222222']);
    $storedSetting = SystemSetting::query()->findOrFail($key);

    expect($storedSetting->getKey())->toBe($key)
        ->and($storedSetting->getIncrementing())->toBeFalse()
        ->and($storedSetting->getKeyType())->toBe('string')
        ->and($storedSetting->value)->toBe('0751222222')
        ->and($storedSetting->updated_by_user_id)->toBeNull()
        ->and($storedSetting->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($storedSetting->updated_at)->toBeInstanceOf(CarbonImmutable::class);
    $this->assertDatabaseHas('system_settings', ['key' => $key]);
});

it('domains/11-admin-settings/data.md §A. Keadaan sekarang: `system_settings`: melakukan cast nilai JSON tanpa kehilangan tipe', function (mixed $value) {
    $setting = SystemSetting::factory()->create(['value' => $value])->refresh();

    expect($setting->value)->toBe($value);
})->with([
    'integer' => [5],
    'boolean' => [true],
    'string' => ['nilai uji'],
    'array' => [[1, 2]],
    'object' => [['capacity' => 5]],
]);

it('OPS-07: menolak key setting yang sama', function () {
    SystemSetting::factory()->create();

    expect(fn () => SystemSetting::factory()->create())->toThrow(UniqueConstraintViolationException::class);
});

it('OPS-07: menyimpan akun pengubah setting', function () {
    $user = User::factory()->create();
    $setting = SystemSetting::factory()->create(['updated_by_user_id' => $user->id]);

    $this->assertDatabaseHas('system_settings', ['key' => $setting->key, 'updated_by_user_id' => $user->id]);
});

it('03-data-model.md §1 dan domains/11-admin-settings/data.md §A. Keadaan sekarang: `system_settings`: menolak akun pengubah yang tidak ada', function () {
    $user = User::factory()->create();
    $userId = $user->id;
    $user->delete();

    expect(fn () => SystemSetting::factory()->create(['updated_by_user_id' => $userId]))->toThrow(QueryException::class);
});

it('03-data-model.md §1 dan domains/11-admin-settings/data.md §A. Keadaan sekarang: `system_settings`: menolak penghapusan akun yang masih dirujuk setting', function () {
    $user = User::factory()->create();
    $setting = SystemSetting::factory()->create(['updated_by_user_id' => $user->id]);

    expect(fn () => $user->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('system_settings', ['key' => $setting->key, 'updated_by_user_id' => $user->id]);
});

it('OPS-07, domains/11-admin-settings/data.md §5: factory membuat setting valid menggunakan key enum yang diizinkan', function () {
    $setting = SystemSetting::factory()->create()->refresh();

    expect($setting->key)->toBe(SystemSettingKey::HelpContactPhone->value)
        ->and($setting->value)->toBeString()->not->toBeEmpty();
    $this->assertDatabaseHas('system_settings', ['key' => $setting->key]);
});
