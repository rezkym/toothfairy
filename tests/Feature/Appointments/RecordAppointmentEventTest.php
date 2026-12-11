<?php

use App\Actions\Appointments\RecordAppointmentEvent;
use App\Enums\AppointmentEventType;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00:00', 'UTC'));
});

it('QUEUE-10, D-115: mencatat status tujuan dari model beserta waktu aktor dan alasan', function (bool $system) {
    $appointment = Appointment::factory()->registered()->create();
    $actor = $system ? null : User::factory()->create();
    $attributes = $appointment->refresh()->getAttributes();

    $event = app(RecordAppointmentEvent::class)->statusChanged(
        $appointment, from: AppointmentStatus::PendingApproval, actor: $actor, reason: 'Disetujui petugas.',
    );

    expect($event)->toBeInstanceOf(AppointmentEvent::class);
    $this->assertDatabaseHas('appointment_events', [
        'id' => $event->id,
        'appointment_id' => $appointment->id,
        'event_type' => AppointmentEventType::StatusChanged->value,
        'from_status' => AppointmentStatus::PendingApproval->value,
        'to_status' => AppointmentStatus::Registered->value,
        'actor_user_id' => $actor?->id,
        'reason' => 'Disetujui petugas.',
        'from_sort_order' => null,
        'to_sort_order' => null,
        'occurred_at' => '2026-11-10 10:00:00',
    ]);
    expect($appointment->fresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseCount('appointment_events', 1);
})->with(['petugas' => false, 'sistem' => true]);

it('D-115, domains/04-booking/data.md §1.2: menerima asal null untuk status awal dan aktor serta alasan opsional', function () {
    $appointment = Appointment::factory()->pendingApproval()->create();

    $event = app(RecordAppointmentEvent::class)->statusChanged($appointment, from: null);

    expect($event->fresh())
        ->from_status->toBeNull()
        ->to_status->toBe(AppointmentStatus::PendingApproval)
        ->actor_user_id->toBeNull()
        ->reason->toBeNull();
});

it('QUEUE-10, D-115: mencatat perubahan urutan tanpa mengubah status nomor antrean atau model', function (bool $system) {
    $appointment = Appointment::factory()->registered()->create(['sort_order' => 4]);
    $actor = $system ? null : User::factory()->create();
    $attributes = $appointment->refresh()->getAttributes();

    $event = app(RecordAppointmentEvent::class)->reordered(
        $appointment, fromSortOrder: 1, actor: $actor, reason: 'Urutan disesuaikan petugas.',
    );

    $this->assertDatabaseHas('appointment_events', [
        'id' => $event->id,
        'appointment_id' => $appointment->id,
        'event_type' => AppointmentEventType::Reordered->value,
        'from_status' => null,
        'to_status' => null,
        'from_sort_order' => 1,
        'to_sort_order' => 4,
        'actor_user_id' => $actor?->id,
        'reason' => 'Urutan disesuaikan petugas.',
        'occurred_at' => '2026-11-10 10:00:00',
    ]);
    expect($appointment->fresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseCount('appointment_events', 1);
})->with(['petugas' => false, 'sistem' => true]);

it('D-115, domains/04-booking/data.md §1.2: alasan dan aktor reorder dapat dikosongkan', function () {
    $appointment = Appointment::factory()->registered()->create(['sort_order' => 2]);

    $event = app(RecordAppointmentEvent::class)->reordered($appointment, fromSortOrder: 1);

    expect($event->fresh())->actor_user_id->toBeNull()->reason->toBeNull();
});

it('QUEUE-10, domains/04-booking/data.md §3: membatalkan kedua jenis event bersama transaksi pemanggil', function () {
    $appointment = Appointment::factory()->registered()->create();

    expect(fn () => DB::transaction(function () use ($appointment): void {
        app(RecordAppointmentEvent::class)->statusChanged($appointment, from: AppointmentStatus::PendingApproval);
        app(RecordAppointmentEvent::class)->reordered($appointment, fromSortOrder: 2);

        throw new RuntimeException('Batalkan perubahan antrean.');
    }))->toThrow(RuntimeException::class, 'Batalkan perubahan antrean.');

    $this->assertDatabaseCount('appointment_events', 0);
});
