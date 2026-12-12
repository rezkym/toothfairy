<?php

use App\Enums\ConsentType;
use App\Models\ConsentText;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('AUTH-15, OPS-09: menyimpan kolom consent_texts persis domains/11-admin-settings/data.md §A. Keadaan sekarang: `consent_texts`', function () {
    $columns = collect(Schema::getColumns('consent_texts'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'consent_type' => ['varchar(30)', false, null, false],
        'version' => ['int unsigned', false, null, false],
        'title' => ['varchar(200)', false, null, false],
        'body' => ['longtext', false, null, false],
        'is_active' => ['tinyint(1)', false, '0', false],
        'published_by_user_id' => ['bigint unsigned', true, null, false],
        'published_at' => ['datetime', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('OPS-09: consent_texts memiliki unique jenis dan versi serta FK penerbit restrict', function () {
    $indexes = collect(Schema::getIndexes('consent_texts'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('consent_texts'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['consent_type', 'version'], 'unique' => true, 'primary' => false],
        ['columns' => ['published_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    expect($foreignKeys)->toBe([
        ['columns' => ['published_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ]);
});

it('OPS-09: teks baru tidak aktif dan belum diterbitkan secara bawaan', function () {
    $text = ConsentText::query()->create([
        'consent_type' => ConsentType::PrivacyNotice, 'version' => 1,
        'title' => 'Persetujuan uji', 'body' => 'Isi persetujuan uji.',
    ])->refresh();

    expect($text->consent_type)->toBe(ConsentType::PrivacyNotice)
        ->and($text->version)->toBe(1)
        ->and($text->is_active)->toBeFalse()
        ->and($text->published_by_user_id)->toBeNull()
        ->and($text->published_at)->toBeNull()
        ->and($text->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($text->updated_at)->toBeInstanceOf(CarbonImmutable::class);
    $this->assertDatabaseHas('consent_texts', ['id' => $text->id, 'consent_type' => 'privacy_notice', 'version' => 1]);
});

it('OPS-09: menyimpan penerbit dan melakukan cast waktu serta boolean', function () {
    $publisher = User::factory()->create();
    $text = ConsentText::factory()->create([
        'published_by_user_id' => $publisher->id, 'published_at' => '2026-11-07 10:00:00', 'is_active' => true,
    ])->refresh();

    expect($text->is_active)->toBeTrue()
        ->and($text->published_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($text->published_at->format('Y-m-d H:i:s'))->toBe('2026-11-07 10:00:00');
    $this->assertDatabaseHas('consent_texts', ['id' => $text->id, 'published_by_user_id' => $publisher->id]);
});

it('OPS-09: menolak jenis dan versi persetujuan yang sama', function () {
    ConsentText::factory()->create(['consent_type' => ConsentType::PrivacyNotice, 'version' => 1]);

    expect(fn () => ConsentText::factory()->create(['consent_type' => ConsentType::PrivacyNotice, 'version' => 1]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('OPS-09: mengizinkan versi berbeda untuk jenis persetujuan yang sama', function () {
    ConsentText::factory()->create(['consent_type' => ConsentType::PrivacyNotice, 'version' => 1]);
    ConsentText::factory()->create(['consent_type' => ConsentType::PrivacyNotice, 'version' => 2]);

    $this->assertDatabaseCount('consent_texts', 2);
});

it('03-data-model.md §1 dan domains/11-admin-settings/data.md §A. Keadaan sekarang: `consent_texts`: menolak penerbit yang tidak ada', function () {
    $publisher = User::factory()->create();
    $publisherId = $publisher->id;
    $publisher->delete();

    expect(fn () => ConsentText::factory()->create(['published_by_user_id' => $publisherId]))->toThrow(QueryException::class);
});

it('03-data-model.md §1 dan domains/11-admin-settings/data.md §A. Keadaan sekarang: `consent_texts`: menolak penghapusan penerbit yang masih dirujuk', function () {
    $publisher = User::factory()->create();
    $text = ConsentText::factory()->create(['published_by_user_id' => $publisher->id]);

    expect(fn () => $publisher->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('consent_texts', ['id' => $text->id, 'published_by_user_id' => $publisher->id]);
});

it('OPS-09, domains/11-admin-settings/data.md §5: factory membuat teks persetujuan valid dengan versi unik', function () {
    $texts = ConsentText::factory()->count(2)->create();

    expect($texts->pluck('version')->unique())->toHaveCount(2);
    foreach ($texts as $text) {
        $text->refresh();
        expect($text->consent_type)->toBe(ConsentType::PrivacyNotice)
            ->and($text->version)->toBeInt()->toBeGreaterThanOrEqual(1)
            ->and($text->title)->toBeString()->not->toBeEmpty()
            ->and(mb_strlen($text->title))->toBeLessThanOrEqual(200)
            ->and($text->body)->toBeString()->not->toBeEmpty();
        $this->assertDatabaseHas('consent_texts', ['id' => $text->id, 'version' => $text->version]);
    }
});
