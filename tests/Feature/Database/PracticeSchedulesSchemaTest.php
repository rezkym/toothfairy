<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

it('SCHED-03: menyimpan kolom practice_schedules persis 03-data-model.md §1 dan domains/03-schedule-sessions/data.md §practice_schedules', function () {
    $columns = collect(Schema::getColumns('practice_schedules'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'day_of_week' => ['tinyint unsigned', false, null, false],
        'start_time' => ['time', false, null, false],
        'end_time' => ['time', false, null, false],
        'session_duration_minutes' => ['smallint unsigned', false, null, false],
        'default_capacity' => ['smallint unsigned', false, null, false],
        'is_active' => ['tinyint(1)', false, '1', false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('domains/03-schedule-sessions/data.md §practice_schedules: indeks scope dan FK practice_schedules memakai restrict', function () {
    $indexes = collect(Schema::getIndexes('practice_schedules'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('practice_schedules'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['doctor_id', 'branch_id', 'is_active'], 'unique' => false, 'primary' => false],
        ['columns' => ['branch_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('SCHED-03: default database jadwal aktif dan timestamp immutable', function () {
    $schedule = PracticeSchedule::query()->create([
        'doctor_id' => Doctor::factory()->create()->id,
        'branch_id' => Branch::factory()->create()->id,
        'day_of_week' => 7,
        'start_time' => '08:00:00',
        'end_time' => '10:00:00',
        'session_duration_minutes' => 1,
        'default_capacity' => 1,
    ])->refresh();

    expect($schedule->is_active)->toBeTrue()
        ->and($schedule->day_of_week)->toBe(7)
        ->and($schedule->session_duration_minutes)->toBe(1)
        ->and($schedule->default_capacity)->toBe(1)
        ->and($schedule->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($schedule->updated_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('domains/03-schedule-sessions/data.md §Pengaturan dan factory, D-89: factory jadwal membuat baris valid dengan relasi dua arah sesuai domains/03-schedule-sessions/data.md §4', function () {
    $schedule = PracticeSchedule::factory()->create()->refresh();
    $doctor = $schedule->doctor()->sole();
    $branch = $schedule->branch()->sole();

    expect($schedule->day_of_week)->toBe(1)
        ->and($schedule->start_time)->toBe('08:00:00')
        ->and($schedule->end_time)->toBe('10:00:00')
        ->and($schedule->session_duration_minutes)->toBe(30)
        ->and($schedule->default_capacity)->toBe(5)
        ->and($schedule->is_active)->toBeTrue()
        ->and($doctor)->toBeInstanceOf(Doctor::class)
        ->and($branch)->toBeInstanceOf(Branch::class)
        ->and($doctor->practiceSchedules()->sole()->is($schedule))->toBeTrue()
        ->and($branch->practiceSchedules()->sole()->is($schedule))->toBeTrue();
    $this->assertDatabaseHas('practice_schedules', ['id' => $schedule->id]);
});

it('SCHED-11: cast jadwal nonaktif tetap false', function () {
    expect(PracticeSchedule::factory()->create(['is_active' => false])->refresh()->is_active)->toBeFalse();
});

it('domains/03-schedule-sessions/data.md §practice_schedules: beberapa blok jadwal pada hari dan scope sama diperbolehkan', function () {
    $schedule = PracticeSchedule::factory()->create();
    PracticeSchedule::factory()->create([
        'doctor_id' => $schedule->doctor_id, 'branch_id' => $schedule->branch_id, 'day_of_week' => $schedule->day_of_week,
        'start_time' => '13:00:00', 'end_time' => '15:00:00',
    ]);

    $this->assertDatabaseCount('practice_schedules', 2);
});

it('03-data-model.md §1 dan domains/03-schedule-sessions/data.md §practice_schedules: FK jadwal menolak referensi yang tidak ada', function (string $column, string $model) {
    $missing = $model::factory()->create();
    $missingId = $missing->id;
    $missing->delete();

    expect(fn () => PracticeSchedule::factory()->create([$column => $missingId]))->toThrow(QueryException::class);
})->with(['dokter' => ['doctor_id', Doctor::class], 'cabang' => ['branch_id', Branch::class]]);

it('03-data-model.md §1 dan domains/03-schedule-sessions/data.md §practice_schedules: FK jadwal melindungi dokter dan cabang', function (string $relation) {
    $schedule = PracticeSchedule::factory()->create();
    $parent = $schedule->{$relation}()->sole();

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('practice_schedules', ['id' => $schedule->id]);
})->with(['doctor', 'branch']);
