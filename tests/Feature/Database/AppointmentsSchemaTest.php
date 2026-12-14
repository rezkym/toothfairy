<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('BOOK-02: menyimpan kolom appointments persis 03-data-model.md §1 dan domains/04-booking/data.md §1.1', function () {
    $columns = collect(Schema::getColumns('appointments'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'reference_number' => ['varchar(20)', false, null, false],
        'patient_id' => ['bigint unsigned', false, null, false],
        'appointment_session_id' => ['bigint unsigned', false, null, false],
        'source' => ['varchar(20)', false, null, false],
        'status' => ['varchar(30)', false, null, false],
        'created_by_user_id' => ['bigint unsigned', false, null, false],
        'approved_by_user_id' => ['bigint unsigned', true, null, false],
        'approved_at' => ['datetime', true, null, false],
        'rejection_reason' => ['varchar(255)', true, null, false],
        'queue_number' => ['smallint unsigned', true, null, false],
        'sort_order' => ['smallint unsigned', true, null, false],
        'checked_in_at' => ['datetime', true, null, false],
        'cancelled_at' => ['datetime', true, null, false],
        'cancelled_by_user_id' => ['bigint unsigned', true, null, false],
        'cancellation_reason' => ['varchar(255)', true, null, false],
        'rescheduled_from_appointment_id' => ['bigint unsigned', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('BOOK-05: unique referensi nomor per sesi indeks dan FK restrict persis domains/04-booking/data.md §1.1', function () {
    $indexes = collect(Schema::getIndexes('appointments'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('appointments'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['reference_number'], 'unique' => true, 'primary' => false],
        ['columns' => ['appointment_session_id', 'queue_number'], 'unique' => true, 'primary' => false],
        ['columns' => ['appointment_session_id', 'status'], 'unique' => false, 'primary' => false],
        ['columns' => ['patient_id', 'status'], 'unique' => false, 'primary' => false],
        ['columns' => ['appointment_session_id', 'sort_order'], 'unique' => false, 'primary' => false],
        ['columns' => ['created_by_user_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['approved_by_user_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['cancelled_by_user_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['rescheduled_from_appointment_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['patient_id'], 'foreign_table' => 'patients', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['appointment_session_id'], 'foreign_table' => 'appointment_sessions', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['created_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['approved_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['cancelled_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['rescheduled_from_appointment_id'], 'foreign_table' => 'appointments', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('domains/04-booking/data.md §1.1: kolom opsional null ketika hanya field wajib disimpan', function () {
    $patient = Patient::factory()->create();
    $session = AppointmentSession::factory()->create();
    $appointment = Appointment::query()->create([
        'reference_number' => 'BK-20261110-0001', 'patient_id' => $patient->id,
        'appointment_session_id' => $session->id, 'source' => 'online', 'status' => 'pending_approval',
        'created_by_user_id' => User::factory()->create()->id,
    ])->refresh();

    foreach (['approved_by_user_id', 'approved_at', 'rejection_reason', 'queue_number', 'sort_order', 'checked_in_at', 'cancelled_at', 'cancelled_by_user_id', 'cancellation_reason', 'rescheduled_from_appointment_id'] as $column) {
        expect($appointment->{$column})->toBeNull();
    }
    expect($appointment->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($appointment->updated_at)->toBeInstanceOf(CarbonImmutable::class);
});

// D-639: no_show tidak lagi memakai kuota (tadinya true) tetapi tetap pendaftaran aktif BOOK-03 lewat scope `occupyingSameSession` (kolom ke-4).
it('domains/04-booking/spec.md §6: cast status, scope pemakai kuota, dan scope pendaftaran aktif sesi yang sama persis sembilan status', function (string $value, AppointmentStatus $status, bool $consumesCapacity, bool $occupiesSameSession) {
    $appointment = Appointment::factory()->create(['status' => $value])->refresh();

    expect($appointment->status)->toBe($status)
        ->and(Appointment::query()->consumingCapacity()->whereKey($appointment->id)->exists())->toBe($consumesCapacity)
        ->and(Appointment::query()->occupyingSameSession()->whereKey($appointment->id)->exists())->toBe($occupiesSameSession);
    $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => $value]);
})->with([
    ['pending_approval', AppointmentStatus::PendingApproval, true, true],
    ['rejected', AppointmentStatus::Rejected, false, false],
    ['registered', AppointmentStatus::Registered, true, true],
    ['waiting', AppointmentStatus::Waiting, true, true],
    ['in_service', AppointmentStatus::InService, true, true],
    ['completed', AppointmentStatus::Completed, true, true],
    ['late', AppointmentStatus::Late, true, true],
    ['no_show', AppointmentStatus::NoShow, false, true],
    ['cancelled', AppointmentStatus::Cancelled, false, false],
]);

it('domains/04-booking/spec.md §6: cast semua sumber pendaftaran', function (string $value, AppointmentSource $source) {
    $appointment = Appointment::factory()->create(['source' => $value])->refresh();

    expect($appointment->source)->toBe($source);
    $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'source' => $value]);
})->with([['online', AppointmentSource::Online], ['offline', AppointmentSource::Offline]]);

it('domains/04-booking/data.md §1.1: cast seluruh waktu pelayanan sebagai datetime immutable UTC', function () {
    $instant = CarbonImmutable::parse('2026-11-09 03:00:00', 'UTC');
    $appointment = Appointment::factory()->create([
        'approved_at' => $instant, 'checked_in_at' => $instant, 'cancelled_at' => $instant,
    ])->refresh();

    foreach (['approved_at', 'checked_in_at', 'cancelled_at'] as $column) {
        expect($appointment->{$column})->toBeInstanceOf(CarbonImmutable::class)->toEqual($instant);
    }
});

it('D-97: factory default dan pendingApproval menghasilkan data online valid tanpa nomor antrean', function (bool $explicitState) {
    $this->travelTo(CarbonImmutable::parse('2026-11-09 03:00:00', 'UTC'));
    $factory = Appointment::factory();
    $appointments = ($explicitState ? $factory->pendingApproval() : $factory)->count(2)->create();

    foreach ($appointments as $appointment) {
        $appointment->refresh();
        $patient = $appointment->patient()->sole();
        expect($appointment->source)->toBe(AppointmentSource::Online)
            ->and($appointment->status)->toBe(AppointmentStatus::PendingApproval)
            ->and($patient->account_user_id)->toBe($appointment->created_by_user_id)
            ->and($patient->appointments()->sole()->is($appointment))->toBeTrue()
            ->and($appointment->session()->sole()->appointments()->sole()->is($appointment))->toBeTrue()
            ->and($appointment->reference_number)->toMatch('/^BK-20261110-\d{4}$/');
        foreach (['approved_by_user_id', 'approved_at', 'rejection_reason', 'queue_number', 'sort_order', 'checked_in_at', 'cancelled_at', 'cancelled_by_user_id', 'cancellation_reason', 'rescheduled_from_appointment_id'] as $column) {
            expect($appointment->{$column})->toBeNull();
        }
    }
    expect($appointments[0]->reference_number)->not->toBe($appointments[1]->reference_number);
})->with([false, true]);

it('D-97: referensi fiktif factory memakai tanggal sesi pada zona cabang', function () {
    $session = AppointmentSession::factory()->create(['starts_at' => '2026-11-10 23:30:00', 'ends_at' => '2026-11-11 00:00:00']);
    $session->branch()->sole()->update(['timezone' => 'Asia/Jakarta']);
    $appointment = Appointment::factory()->for($session, 'session')->create();

    expect($appointment->reference_number)->toMatch('/^BK-20261111-\d{4}$/');
});

it('domains/04-booking/data.md §5, D-97: registered dan late menyimpan fixture persetujuan petugas', function (string $state, AppointmentStatus $status) {
    $this->travelTo(CarbonImmutable::parse('2026-11-09 03:00:00', 'UTC'));
    $appointment = Appointment::factory()->{$state}()->create()->refresh();

    expect($appointment->source)->toBe(AppointmentSource::Offline)
        ->and($appointment->status)->toBe($status)
        ->and($appointment->approved_by_user_id)->toBe($appointment->created_by_user_id)
        ->and($appointment->approved_at)->toEqual(now())
        ->and($appointment->queue_number)->toBe(1)
        ->and($appointment->sort_order)->toBe(1)
        ->and($appointment->checked_in_at)->toBeNull();
})->with([['registered', AppointmentStatus::Registered], ['late', AppointmentStatus::Late]]);

it('domains/04-booking/data.md §4, D-97: relasi reschedule dua arah dan pointer sedang dilayani opsional', function () {
    $old = Appointment::factory()->create(['status' => AppointmentStatus::Cancelled]);
    $appointment = Appointment::factory()->create(['rescheduled_from_appointment_id' => $old->id]);
    $session = $appointment->session()->sole();

    expect($old->rescheduledFromAppointment()->first())->toBeNull()
        ->and($appointment->rescheduledAppointment()->first())->toBeNull()
        ->and($appointment->rescheduledFromAppointment()->sole()->is($old))->toBeTrue()
        ->and($old->rescheduledAppointment()->sole()->is($appointment))->toBeTrue()
        ->and($session->currentAppointment()->first())->toBeNull();
    $session->update(['current_appointment_id' => $appointment->id]);
    expect($session->refresh()->currentAppointment()->sole()->is($appointment))->toBeTrue();
});

it('BOOK-05: menolak reference_number duplikat', function () {
    $appointment = Appointment::factory()->create();

    expect(fn () => Appointment::factory()->create(['reference_number' => $appointment->reference_number]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('BOOK-05: menolak nomor antrean sama dalam satu sesi', function () {
    $appointment = Appointment::factory()->registered()->create();

    expect(fn () => Appointment::factory()->registered()->create(['appointment_session_id' => $appointment->appointment_session_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('domains/04-booking/data.md §1.1: nomor boleh sama lintas sesi serta banyak pending null dalam sesi sama', function () {
    $appointment = Appointment::factory()->registered()->create();
    Appointment::factory()->registered()->create();
    Appointment::factory()->count(2)->create(['appointment_session_id' => $appointment->appointment_session_id]);

    $this->assertDatabaseCount('appointments', 4);
});

it('03-data-model.md §1 dan domains/04-booking/data.md §1.1: FK pendaftaran menolak referensi yang tidak ada', function (string $column, string $table) {
    // D-547: raw() belum bernomor; nomor eksplisit menjaga agar yang gagal adalah FK, bukan kolom nomor yang kosong.
    $attributes = Appointment::factory()->raw(['reference_number' => 'BK-20261110-0001']);
    $attributes[$column] = (int) DB::table($table)->max('id') + 1;

    expect(fn () => Appointment::query()->create($attributes))->toThrow(QueryException::class);
})->with([
    ['patient_id', 'patients'], ['appointment_session_id', 'appointment_sessions'],
    ['created_by_user_id', 'users'], ['approved_by_user_id', 'users'],
    ['cancelled_by_user_id', 'users'], ['rescheduled_from_appointment_id', 'appointments'],
]);

it('03-data-model.md §1 dan domains/04-booking/data.md §1.1: FK restrict melindungi induk pendaftaran', function (string $column, string $model) {
    $parent = $model::factory()->create();
    $appointment = Appointment::factory()->create([$column => $parent->id]);

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);
})->with([
    ['patient_id', Patient::class], ['appointment_session_id', AppointmentSession::class],
    ['created_by_user_id', User::class], ['approved_by_user_id', User::class],
    ['cancelled_by_user_id', User::class], ['rescheduled_from_appointment_id', Appointment::class],
]);

it('03-data-model.md §4: menghapus fixture pendaftaran men-null-kan pointer sesi', function () {
    $appointment = Appointment::factory()->create();
    $session = $appointment->session()->sole();
    $session->update(['current_appointment_id' => $appointment->id]);
    $appointment->delete();

    expect($session->refresh()->current_appointment_id)->toBeNull();
    $this->assertDatabaseHas('appointment_sessions', ['id' => $session->id]);
});
