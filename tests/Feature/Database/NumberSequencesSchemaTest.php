<?php

use App\Models\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('DL-15: menyimpan kolom number_sequences persis 03-data-model.md §5', function () {
    $columns = collect(Schema::getColumns('number_sequences'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'key' => ['varchar(50)', false, null, false],
        'last_number' => ['int unsigned', false, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('DL-15: number_sequences hanya memiliki primary key string tanpa foreign key', function () {
    $indexes = collect(Schema::getIndexes('number_sequences'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();

    expect($indexes)->toBe([
        ['columns' => ['key'], 'unique' => true, 'primary' => true],
    ])->and(Schema::getForeignKeys('number_sequences'))->toBe([]);
});

it('DL-15: model mencari dan memperbarui urutan berdasarkan primary key string', function () {
    $sequence = NumberSequence::query()->create(['key' => 'medical_record:2026', 'last_number' => 0]);
    $sequence->update(['last_number' => 2]);
    $storedSequence = NumberSequence::query()->findOrFail('medical_record:2026');

    expect($storedSequence->getKey())->toBe('medical_record:2026')
        ->and($storedSequence->last_number)->toBe(2)
        ->and($storedSequence->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($storedSequence->updated_at)->toBeInstanceOf(CarbonImmutable::class);
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => 2]);
});

it('DL-15: menolak key urutan yang sama', function () {
    NumberSequence::factory()->create(['key' => 'medical_record:2026']);

    expect(fn () => NumberSequence::factory()->create(['key' => 'medical_record:2026']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('DL-15, 06-testing-konvensi.md §Factory dan data uji: factory membuat urutan valid tanpa reservasi nomor', function () {
    $sequences = NumberSequence::factory()->count(2)->create();

    expect($sequences->pluck('key')->unique())->toHaveCount(2);
    foreach ($sequences as $sequence) {
        expect($sequence->key)->toBeString()->not->toBeEmpty()
            ->and(mb_strlen($sequence->key))->toBeLessThanOrEqual(50)
            ->and($sequence->refresh()->last_number)->toBeInt()->toBeGreaterThanOrEqual(0);
        $this->assertDatabaseHas('number_sequences', ['key' => $sequence->key, 'last_number' => $sequence->last_number]);
    }
});
