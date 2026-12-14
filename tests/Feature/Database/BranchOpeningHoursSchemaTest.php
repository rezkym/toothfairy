<?php

use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

/*
| Skema dua tabel jam buka cabang (D-618; domains/02-access-organization/data.md §1.10): kolom, tipe, null, bawaan,
| indeks unik, dan semua FK restrict.
*/

/** @return array<string, array<string, mixed>> */
function openingHoursColumns(string $table): array
{
    return collect(Schema::getColumns($table))->keyBy('name')->all();
}

it('D-618: branch_opening_hours memuat kolom, tipe, null, dan indeks unik (branch_id, day_of_week)', function () {
    $columns = openingHoursColumns('branch_opening_hours');

    expect(array_keys($columns))->toBe(['id', 'branch_id', 'day_of_week', 'opens_at', 'closes_at', 'created_at', 'updated_at'])
        ->and($columns['branch_id']['nullable'])->toBeFalse()
        ->and($columns['day_of_week']['type'])->toBe('tinyint unsigned')
        ->and($columns['day_of_week']['nullable'])->toBeFalse()
        ->and($columns['opens_at']['type_name'])->toBe('time')
        ->and($columns['opens_at']['nullable'])->toBeFalse()
        ->and($columns['closes_at']['type_name'])->toBe('time')
        ->and($columns['closes_at']['nullable'])->toBeFalse()
        ->and($columns['created_at']['nullable'])->toBeTrue()
        ->and($columns['updated_at']['nullable'])->toBeTrue();

    $unique = collect(Schema::getIndexes('branch_opening_hours'))->first(fn (array $index): bool => $index['unique'] && ! $index['primary']);
    expect($unique['columns'])->toBe(['branch_id', 'day_of_week']);
});

it('D-618: branch_opening_exceptions memuat kolom, bawaan is_closed true, dan indeks unik (branch_id, date)', function () {
    $columns = openingHoursColumns('branch_opening_exceptions');

    expect(array_keys($columns))->toBe(['id', 'branch_id', 'date', 'is_closed', 'opens_at', 'closes_at', 'reason', 'created_by_user_id', 'created_at', 'updated_at'])
        ->and($columns['date']['type_name'])->toBe('date')
        ->and($columns['date']['nullable'])->toBeFalse()
        ->and($columns['is_closed']['nullable'])->toBeFalse()
        ->and((string) $columns['is_closed']['default'])->toBe('1')
        ->and($columns['opens_at']['type_name'])->toBe('time')
        ->and($columns['opens_at']['nullable'])->toBeTrue()
        ->and($columns['closes_at']['nullable'])->toBeTrue()
        ->and($columns['reason']['type'])->toBe('varchar(255)')
        ->and($columns['reason']['nullable'])->toBeTrue()
        ->and($columns['created_by_user_id']['nullable'])->toBeFalse();

    $unique = collect(Schema::getIndexes('branch_opening_exceptions'))->first(fn (array $index): bool => $index['unique'] && ! $index['primary']);
    expect($unique['columns'])->toBe(['branch_id', 'date']);
});

it('D-618: semua FK jam buka cabang memakai aksi hapus restrict', function (string $table, array $expected) {
    $foreignKeys = collect(Schema::getForeignKeys($table))->mapWithKeys(fn (array $fk): array => [$fk['columns'][0] => [$fk['foreign_table'], $fk['on_delete']]])->all();

    expect($foreignKeys)->toBe($expected);
})->with([
    'jam mingguan' => ['branch_opening_hours', ['branch_id' => ['branches', 'restrict']]],
    'pengecualian' => ['branch_opening_exceptions', ['branch_id' => ['branches', 'restrict'], 'created_by_user_id' => ['users', 'restrict']]],
]);

it('D-618: indeks unik menolak dua jam buka untuk cabang dan hari yang sama serta dua pengecualian untuk cabang dan tanggal yang sama', function () {
    $branch = Branch::factory()->create();
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 2]);
    BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => '2026-12-25']);

    expect(fn () => BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 2]))->toThrow(QueryException::class)
        ->and(fn () => BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => '2026-12-25']))->toThrow(QueryException::class);
});

it('D-618: relasi Branch::openingHours dan Branch::openingExceptions, pengecualian bawaan tutup tanpa jam', function () {
    $branch = Branch::factory()->create();
    $hour = BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 1, 'opens_at' => '08:00', 'closes_at' => '16:30']);
    $exception = BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => '2026-12-25']);

    expect($branch->openingHours()->sole()->is($hour))->toBeTrue()
        ->and($hour->refresh()->opens_at)->toBe('08:00')->and($hour->closes_at)->toBe('16:30')
        ->and($branch->openingExceptions()->sole()->is($exception))->toBeTrue()
        ->and($exception->refresh()->is_closed)->toBeTrue()->and($exception->opens_at)->toBeNull()->and($exception->closes_at)->toBeNull()
        ->and($exception->createdByUser)->toBeInstanceOf(User::class);
});
