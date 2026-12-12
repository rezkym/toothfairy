<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\ScheduleException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('SCHED-04: menyimpan kolom schedule_exceptions persis 03-data-model.md §1 dan domains/03-schedule-sessions/data.md §schedule_exceptions tanpa kind', function () {
    $columns = collect(Schema::getColumns('schedule_exceptions'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'date' => ['date', false, null, false],
        'reason' => ['varchar(255)', true, null, false],
        'created_by_user_id' => ['bigint unsigned', false, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('domains/03-schedule-sessions/data.md §schedule_exceptions: pengecualian unique per dokter cabang tanggal dan FK restrict', function () {
    $indexes = collect(Schema::getIndexes('schedule_exceptions'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('schedule_exceptions'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['doctor_id', 'branch_id', 'date'], 'unique' => true, 'primary' => false],
        ['columns' => ['branch_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['created_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['created_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('SCHED-04: alasan boleh kosong dan tanggal serta timestamp immutable', function () {
    $exception = ScheduleException::query()->create([
        'doctor_id' => Doctor::factory()->create()->id,
        'branch_id' => Branch::factory()->create()->id,
        'date' => '2026-11-10',
        'created_by_user_id' => User::factory()->create()->id,
    ])->refresh();

    expect($exception->reason)->toBeNull()
        ->and($exception->date)->toBeInstanceOf(CarbonImmutable::class)
        ->and($exception->date->format('Y-m-d'))->toBe('2026-11-10')
        ->and($exception->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($exception->updated_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('domains/03-schedule-sessions/data.md §Pengaturan dan factory, D-89: factory pengecualian valid dengan pembuat dokter dan relasi scope dua arah', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-09 03:00:00', 'UTC'));
    $exception = ScheduleException::factory()->create()->refresh();
    $doctor = $exception->doctor()->sole();
    $branch = $exception->branch()->sole();

    expect($exception->date->format('Y-m-d'))->toBe('2026-11-10')
        ->and($exception->reason)->toBeNull()
        ->and($exception->createdByUser()->sole()->id)->toBe($doctor->user_id)
        ->and($branch)->toBeInstanceOf(Branch::class)
        ->and($doctor->scheduleExceptions()->sole()->is($exception))->toBeTrue()
        ->and($branch->scheduleExceptions()->sole()->is($exception))->toBeTrue();
    $this->assertDatabaseHas('schedule_exceptions', ['id' => $exception->id]);
});

it('domains/03-schedule-sessions/data.md §schedule_exceptions: menolak tanggal duplikat pada scope dokter cabang yang sama', function () {
    $exception = ScheduleException::factory()->create();

    expect(fn () => ScheduleException::factory()->create([
        'doctor_id' => $exception->doctor_id, 'branch_id' => $exception->branch_id, 'date' => $exception->date,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('domains/03-schedule-sessions/data.md §schedule_exceptions: mengizinkan tanggal sama di scope lain dan tanggal berbeda pada scope sama', function () {
    $exception = ScheduleException::factory()->create();
    ScheduleException::factory()->create(['branch_id' => $exception->branch_id, 'date' => $exception->date]);
    ScheduleException::factory()->create(['doctor_id' => $exception->doctor_id, 'date' => $exception->date]);
    ScheduleException::factory()->create([
        'doctor_id' => $exception->doctor_id, 'branch_id' => $exception->branch_id,
        'date' => $exception->date->addDay(), 'reason' => 'Cuti',
    ]);

    $this->assertDatabaseCount('schedule_exceptions', 4);
    $this->assertDatabaseHas('schedule_exceptions', ['reason' => 'Cuti']);
});

it('03-data-model.md §1 dan domains/03-schedule-sessions/data.md §schedule_exceptions: FK pengecualian menolak referensi yang tidak ada', function (string $column, string $model) {
    $missing = $model::factory()->create();
    $missingId = $missing->id;
    $missing->delete();

    $attributes = ['created_by_user_id' => User::factory()->create()->id, $column => $missingId];

    expect(fn () => ScheduleException::factory()->create($attributes))->toThrow(QueryException::class);
})->with([
    'dokter' => ['doctor_id', Doctor::class], 'cabang' => ['branch_id', Branch::class], 'pembuat' => ['created_by_user_id', User::class],
]);

it('03-data-model.md §1 dan domains/03-schedule-sessions/data.md §schedule_exceptions: FK pengecualian melindungi dokter cabang dan pembuat', function (string $relation) {
    $exception = ScheduleException::factory()->create(['created_by_user_id' => User::factory()]);
    $parent = $exception->{$relation}()->sole();

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('schedule_exceptions', ['id' => $exception->id]);
})->with(['doctor', 'branch', 'createdByUser']);
