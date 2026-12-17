<?php

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('SCHED-05: menyimpan kolom appointment_sessions persis 03-data-model.md §1 dan §4 serta domains/03-schedule-sessions/data.md §appointment_sessions', function () {
    $columns = collect(Schema::getColumns('appointment_sessions'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'practice_schedule_id' => ['bigint unsigned', true, null, false],
        'starts_at' => ['datetime', false, null, false],
        'ends_at' => ['datetime', false, null, false],
        'capacity' => ['smallint unsigned', false, null, false],
        'state' => ['varchar(20)', false, 'open', false],
        'attention_reason' => ['varchar(255)', true, null, false],
        'current_appointment_id' => ['bigint unsigned', true, null, false],
        'queue_version' => ['int unsigned', false, '0', false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
        'issued_starts_at' => ['datetime', true, null, false],
        'issued_ends_at' => ['datetime', true, null, false],
        'active_starts_at' => ['datetime', true, null, false],
        'actual_started_at' => ['datetime', true, null, false],
        'delay_minutes' => ['smallint unsigned', true, null, false],
        'delay_reason' => ['varchar(40)', true, null, false],
        'delay_note' => ['varchar(255)', true, null, false],
        'delay_set_at' => ['datetime', true, null, false],
        'delay_set_by_user_id' => ['bigint unsigned', true, null, false],
    ]);
    expect(Schema::hasTable('queue_service_states'))->toBeFalse();
});

it('domains/03-schedule-sessions/data.md §appointment_sessions dan 03-data-model.md §4: unique sesi indeks polling FK restrict dan pointer nullOnDelete', function () {
    $indexes = collect(Schema::getIndexes('appointment_sessions'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('appointment_sessions'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['doctor_id', 'active_starts_at'], 'unique' => true, 'primary' => false],
        ['columns' => ['issued_starts_at', 'issued_ends_at', 'practice_schedule_id'], 'unique' => true, 'primary' => false],
        ['columns' => ['practice_schedule_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['doctor_id', 'starts_at'], 'unique' => false, 'primary' => false],
        ['columns' => ['branch_id', 'starts_at'], 'unique' => false, 'primary' => false],
        ['columns' => ['doctor_id', 'branch_id', 'starts_at', 'state'], 'unique' => false, 'primary' => false],
        ['columns' => ['current_appointment_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['delay_set_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['practice_schedule_id'], 'foreign_table' => 'practice_schedules', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['current_appointment_id'], 'foreign_table' => 'appointments', 'foreign_columns' => ['id'], 'on_delete' => 'set null'],
        ['columns' => ['delay_set_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('domains/03-schedule-sessions/data.md §appointment_sessions: default database sesi manual Open pointer null versi nol dan waktu immutable', function () {
    $session = AppointmentSession::query()->create([
        'doctor_id' => Doctor::factory()->create()->id,
        'branch_id' => Branch::factory()->create()->id,
        'starts_at' => '2026-11-10 08:00:00', 'ends_at' => '2026-11-10 08:30:00', 'capacity' => 1,
    ])->refresh();

    expect($session->practice_schedule_id)->toBeNull()
        ->and($session->current_appointment_id)->toBeNull()
        ->and($session->queue_version)->toBe(0)
        ->and($session->state)->toBe(SessionState::Open)
        ->and($session->capacity)->toBe(1)
        ->and($session->starts_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($session->ends_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($session->starts_at->format('Y-m-d H:i:s P'))->toBe('2026-11-10 08:00:00 +00:00')
        ->and($session->ends_at->format('Y-m-d H:i:s P'))->toBe('2026-11-10 08:30:00 +00:00')
        ->and($session->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($session->updated_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('domains/03-schedule-sessions/spec.md §6: cast setiap nilai SessionState tanpa menambah state waktu', function (string $value, SessionState $state) {
    $session = AppointmentSession::factory()->create(['state' => $value])->refresh();

    expect($session->state)->toBe($state);
    $this->assertDatabaseHas('appointment_sessions', ['id' => $session->id, 'state' => $value]);
})->with([
    'dibuka' => ['open', SessionState::Open], 'ditutup' => ['closed', SessionState::Closed], 'dibatalkan' => ['cancelled', SessionState::Cancelled],
]);

it('domains/03-schedule-sessions/data.md §Pengaturan dan factory, D-89: factory sesi manual valid dengan relasi scope dua arah', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-09 03:00:00', 'UTC'));
    $session = AppointmentSession::factory()->create()->refresh();
    $doctor = $session->doctor()->sole();
    $branch = $session->branch()->sole();

    expect($session->practice_schedule_id)->toBeNull()
        ->and($session->practiceSchedule()->first())->toBeNull()
        ->and($session->starts_at->format('Y-m-d H:i:s'))->toBe('2026-11-10 08:00:00')
        ->and($session->ends_at->format('Y-m-d H:i:s'))->toBe('2026-11-10 08:30:00')
        ->and($session->capacity)->toBe(5)
        ->and($session->state)->toBe(SessionState::Open)
        ->and($session->current_appointment_id)->toBeNull()
        ->and($session->queue_version)->toBe(0)
        ->and($doctor->appointmentSessions()->sole()->is($session))->toBeTrue()
        ->and($branch->appointmentSessions()->sole()->is($session))->toBeTrue();
});

it('domains/03-schedule-sessions/data.md §4: sesi terhubung jadwal rutin dua arah dan dapat menjadi sesi manual', function () {
    $schedule = PracticeSchedule::factory()->create();
    $session = AppointmentSession::factory()->for($schedule)->create([
        'doctor_id' => $schedule->doctor_id, 'branch_id' => $schedule->branch_id,
    ]);

    expect($session->practiceSchedule()->sole()->is($schedule))->toBeTrue()
        ->and($schedule->appointmentSessions()->sole()->is($session))->toBeTrue();
    $session->update(['practice_schedule_id' => null]);
    expect($session->refresh()->practiceSchedule()->first())->toBeNull();
});

it('domains/03-schedule-sessions/data.md §Pengaturan dan factory: running dan finished ditentukan waktu UTC dengan state tetap Open', function (string $factoryState, string $start, string $end, bool $running, bool $finished) {
    $this->travelTo(CarbonImmutable::parse('2026-11-09 03:00:00', 'UTC'));
    $session = AppointmentSession::factory()->{$factoryState}()->create()->refresh();

    expect($session->starts_at->format('Y-m-d H:i:s'))->toBe($start)
        ->and($session->ends_at->format('Y-m-d H:i:s'))->toBe($end)
        ->and($session->state)->toBe(SessionState::Open)
        ->and(ClinicClock::isSessionRunning($session->starts_at, $session->ends_at))->toBe($running)
        ->and(ClinicClock::isSessionFinished($session->ends_at))->toBe($finished);
})->with([
    'berjalan' => ['running', '2026-11-09 02:45:00', '2026-11-09 03:15:00', true, false],
    'selesai' => ['finished', '2026-11-09 02:00:00', '2026-11-09 02:30:00', false, true],
]);

it('domains/03-schedule-sessions/data.md §Pengaturan dan factory, D-89: withCapacity hanya mengubah kapasitas dan dapat digabung dengan state waktu', function (string $factoryState) {
    $this->travelTo(CarbonImmutable::parse('2026-11-09 03:00:00', 'UTC'));
    $base = AppointmentSession::factory()->{$factoryState}()->raw();
    $withCapacity = AppointmentSession::factory()->{$factoryState}()->withCapacity(1)->raw();
    unset($base['doctor_id'], $base['branch_id'], $withCapacity['doctor_id'], $withCapacity['branch_id']);

    expect($withCapacity)->toEqual(array_replace($base, ['capacity' => 1]));
    expect(AppointmentSession::factory()->{$factoryState}()->withCapacity(1)->create()->refresh()->capacity)->toBe(1);
})->with(['running', 'finished']);

it('D-644, domains/03-schedule-sessions/data.md §appointment_sessions: menolak dua sesi aktif dokter dengan starts_at sama walaupun cabang berbeda', function (SessionState $first, SessionState $second) {
    $session = AppointmentSession::factory()->create(['state' => $first]);

    expect(fn () => AppointmentSession::factory()->create([
        'doctor_id' => $session->doctor_id, 'starts_at' => $session->starts_at, 'ends_at' => $session->ends_at, 'state' => $second,
    ]))->toThrow(UniqueConstraintViolationException::class);
})->with([SessionState::Open, SessionState::Closed])->with([SessionState::Open, SessionState::Closed]);

it('PK-25, D-644: sesi Dibatalkan tidak menempati jam mulai, dan membukanya kembali ditahan database selama jamnya dipakai', function () {
    $cancelled = AppointmentSession::factory()->create(['state' => SessionState::Cancelled]);
    $sameStart = ['doctor_id' => $cancelled->doctor_id, 'starts_at' => $cancelled->starts_at, 'ends_at' => $cancelled->ends_at];
    AppointmentSession::factory()->create($sameStart + ['state' => SessionState::Cancelled]);
    AppointmentSession::factory()->create($sameStart);

    $this->assertDatabaseCount('appointment_sessions', 3);
    expect(fn () => $cancelled->update(['state' => SessionState::Open]))->toThrow(UniqueConstraintViolationException::class);
});

it('PK-25, D-644: satu slot jadwal hanya dapat diingat satu sesi, sesi manual tidak dibatasi', function () {
    $schedule = PracticeSchedule::factory()->create();
    $attributes = ['doctor_id' => $schedule->doctor_id, 'branch_id' => $schedule->branch_id, 'practice_schedule_id' => $schedule->id];
    $issued = ['issued_starts_at' => '2026-12-21 01:00:00', 'issued_ends_at' => '2026-12-21 02:00:00'];
    AppointmentSession::factory()->create($attributes + $issued + ['starts_at' => '2026-12-21 03:00:00', 'ends_at' => '2026-12-21 04:00:00']);

    expect(fn () => AppointmentSession::factory()->create($attributes + $issued + ['starts_at' => '2026-12-21 05:00:00', 'ends_at' => '2026-12-21 06:00:00']))
        ->toThrow(UniqueConstraintViolationException::class);
    AppointmentSession::factory()->create($attributes + ['issued_starts_at' => '2026-12-21 01:00:00', 'issued_ends_at' => '2026-12-21 02:30:00']);
    AppointmentSession::factory()->count(2)->create();
    $this->assertDatabaseCount('appointment_sessions', 4);
});

it('PK-25, D-644: factory mengisi ingatan sesi hasil jadwal dari jam sesinya kecuali disebut, dan mengosongkannya pada sesi manual', function () {
    $schedule = PracticeSchedule::factory()->create();
    $times = ['starts_at' => '2026-12-21 01:00:00', 'ends_at' => '2026-12-21 02:00:00'];
    $memory = fn (AppointmentSession $session): array => [$session->refresh()->issued_starts_at?->toDateTimeString(), $session->issued_ends_at?->toDateTimeString()];

    expect($memory(AppointmentSession::factory()->for($schedule)->create($times)))->toBe(array_values($times))
        ->and($memory(AppointmentSession::factory()->for($schedule)->create($times + ['issued_starts_at' => '2026-12-28 01:00:00', 'issued_ends_at' => '2026-12-28 02:00:00'])))
        ->toBe(['2026-12-28 01:00:00', '2026-12-28 02:00:00'])
        ->and($memory(AppointmentSession::factory()->create($times)))->toBe([null, null]);
});

it('domains/03-schedule-sessions/data.md §appointment_sessions: dokter lain boleh mulai bersamaan dan dokter sama boleh mulai berbeda', function () {
    $session = AppointmentSession::factory()->create();
    AppointmentSession::factory()->create(['branch_id' => $session->branch_id, 'starts_at' => $session->starts_at]);
    AppointmentSession::factory()->create([
        'doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id,
        'starts_at' => $session->starts_at->addHour(), 'ends_at' => $session->ends_at->addHour(),
    ]);

    $this->assertDatabaseCount('appointment_sessions', 3);
});

it('03-data-model.md §4: pointer menolak referensi pendaftaran yang tidak ada', function () {
    expect(fn () => AppointmentSession::factory()->create(['current_appointment_id' => PHP_INT_MAX, 'queue_version' => 1]))
        ->toThrow(QueryException::class);
});

it('03-data-model.md §1 dan domains/03-schedule-sessions/data.md §appointment_sessions: FK sesi menolak referensi yang tidak ada', function (string $column, string $model) {
    $missing = $model::factory()->create();
    $missingId = $missing->id;
    $missing->delete();

    expect(fn () => AppointmentSession::factory()->create([$column => $missingId]))->toThrow(QueryException::class);
})->with([
    'dokter' => ['doctor_id', Doctor::class], 'cabang' => ['branch_id', Branch::class], 'jadwal' => ['practice_schedule_id', PracticeSchedule::class],
]);

it('03-data-model.md §1 dan domains/03-schedule-sessions/data.md §appointment_sessions: FK sesi melindungi dokter cabang dan jadwal', function (string $relation) {
    $schedule = PracticeSchedule::factory()->create();
    $session = AppointmentSession::factory()->for($schedule)->create([
        'doctor_id' => $schedule->doctor_id, 'branch_id' => $schedule->branch_id,
    ]);
    $parent = $session->{$relation}()->sole();

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('appointment_sessions', ['id' => $session->id]);
})->with(['doctor', 'branch', 'practiceSchedule']);
