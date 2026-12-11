<?php

use App\Enums\AppointmentEventType;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('QUEUE-10: kolom appointment_events persis domains/04-booking/data.md §1.2 tanpa timestamps', function () {
    $columns = collect(Schema::getColumns('appointment_events'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'appointment_id' => ['bigint unsigned', false, null, false],
        'event_type' => ['varchar(30)', false, null, false],
        'from_status' => ['varchar(30)', true, null, false],
        'to_status' => ['varchar(30)', true, null, false],
        'from_sort_order' => ['smallint unsigned', true, null, false],
        'to_sort_order' => ['smallint unsigned', true, null, false],
        'actor_user_id' => ['bigint unsigned', true, null, false],
        'reason' => ['varchar(255)', true, null, false],
        'occurred_at' => ['datetime', false, null, false],
    ]);
});

it('QUEUE-10: indeks appointment_id occurred_at dan FK restrict sesuai domains/04-booking/data.md §1.2', function () {
    $indexes = collect(Schema::getIndexes('appointment_events'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('appointment_events'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['appointment_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['occurred_at'], 'unique' => false, 'primary' => false],
        ['columns' => ['actor_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['appointment_id'], 'foreign_table' => 'appointments', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['actor_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('domains/04-booking/data.md §1.2: kolom opsional null dengan occurred_at tanpa waktu otomatis', function () {
    $event = AppointmentEvent::query()->create([
        'appointment_id' => Appointment::factory()->create()->id,
        'event_type' => 'reordered', 'occurred_at' => now(),
    ])->refresh();

    foreach (['from_status', 'to_status', 'from_sort_order', 'to_sort_order', 'actor_user_id', 'reason'] as $column) {
        expect($event->{$column})->toBeNull();
    }
    expect($event->timestamps)->toBeFalse()
        ->and($event->getAttributes())->not->toHaveKeys(['created_at', 'updated_at']);
});

it('domains/04-booking/spec.md §6: cast semua jenis event', function (string $value, AppointmentEventType $type) {
    $event = AppointmentEvent::factory()->create(['event_type' => $value])->refresh();

    expect($event->event_type)->toBe($type);
    $this->assertDatabaseHas('appointment_events', ['id' => $event->id, 'event_type' => $value]);
})->with([['status_changed', AppointmentEventType::StatusChanged], ['reordered', AppointmentEventType::Reordered]]);

it('domains/04-booking/spec.md §6: cast semua nilai status asal dan tujuan event', function (string $value, AppointmentStatus $status) {
    $event = AppointmentEvent::factory()->create(['from_status' => $value, 'to_status' => $value])->refresh();

    expect($event->from_status)->toBe($status)->and($event->to_status)->toBe($status);
    $this->assertDatabaseHas('appointment_events', ['id' => $event->id, 'from_status' => $value, 'to_status' => $value]);
})->with([
    ['pending_approval', AppointmentStatus::PendingApproval], ['rejected', AppointmentStatus::Rejected],
    ['registered', AppointmentStatus::Registered], ['waiting', AppointmentStatus::Waiting],
    ['in_service', AppointmentStatus::InService], ['completed', AppointmentStatus::Completed],
    ['late', AppointmentStatus::Late], ['no_show', AppointmentStatus::NoShow], ['cancelled', AppointmentStatus::Cancelled],
]);

it('D-97: factory event valid mencatat status awal aktor sistem dan waktu immutable UTC', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-09 03:00:00', 'UTC'));
    $event = AppointmentEvent::factory()->create()->refresh();
    $appointment = $event->appointment()->sole();

    expect($event->event_type)->toBe(AppointmentEventType::StatusChanged)
        ->and($event->from_status)->toBeNull()
        ->and($event->to_status)->toBe(AppointmentStatus::PendingApproval)
        ->and($event->from_sort_order)->toBeNull()
        ->and($event->to_sort_order)->toBeNull()
        ->and($event->actor_user_id)->toBeNull()
        ->and($event->reason)->toBeNull()
        ->and($event->occurred_at)->toBeInstanceOf(CarbonImmutable::class)->toEqual(now())
        ->and($appointment->events()->sole()->is($event))->toBeTrue();
});

it('domains/04-booking/data.md §1.2: menyimpan urutan aktor alasan dan beberapa event waktu sama', function () {
    $appointment = Appointment::factory()->create();
    $actor = User::factory()->create();
    $events = AppointmentEvent::factory()->count(2)->create([
        'appointment_id' => $appointment->id, 'event_type' => AppointmentEventType::Reordered,
        'from_status' => null, 'to_status' => null, 'from_sort_order' => 2, 'to_sort_order' => 1,
        'actor_user_id' => $actor->id, 'reason' => 'Kebutuhan pelayanan', 'occurred_at' => now(),
    ]);

    foreach ($events as $event) {
        $event->refresh();
        expect($event->from_sort_order)->toBe(2)->and($event->to_sort_order)->toBe(1)
            ->and($event->actor_user_id)->toBe($actor->id)->and($event->reason)->toBe('Kebutuhan pelayanan');
    }
    expect($appointment->events()->count())->toBe(2);
});

it('03-data-model.md §1 dan domains/04-booking/data.md §1.2: FK event menolak referensi yang tidak ada', function (string $column, string $table) {
    $attributes = AppointmentEvent::factory()->raw();
    $attributes[$column] = (int) DB::table($table)->max('id') + 1;

    expect(fn () => AppointmentEvent::query()->create($attributes))->toThrow(QueryException::class);
})->with([['appointment_id', 'appointments'], ['actor_user_id', 'users']]);

it('03-data-model.md §1 dan domains/04-booking/data.md §1.2: FK event melindungi induk pendaftaran dan aktor', function (string $column, string $model) {
    $parent = $model::factory()->create();
    $event = AppointmentEvent::factory()->create([$column => $parent->id]);

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('appointment_events', ['id' => $event->id]);
})->with([['appointment_id', Appointment::class], ['actor_user_id', User::class]]);
