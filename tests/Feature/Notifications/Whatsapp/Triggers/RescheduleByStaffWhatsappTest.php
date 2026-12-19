<?php

use App\Actions\Appointments\RescheduleAppointment;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Models\Appointment;
use App\Models\AppointmentWhatsappMessage;
use App\Notifications\AppointmentRescheduled;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/* PK-44.P, domains/09-notifications/spec.md §4.4 dan §6 (DIPINDAHKAN), D-846, D-849, D-854: kaitan menunjuk pendaftaran pengganti di sesi baru. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->old = $this->scenario->appointment;
    $this->target = TriggerData::laterSession($this->scenario, '2036-11-11 03:00:00', '2036-11-11 03:30:00');
    $this->move = fn (array $payload) => $this->actingAs($this->scenario->assistant)->postJson(
        route('staff.appointments.reschedule', $this->old), ['appointment_session_id' => $this->target->id, 'reason' => 'Dokter berhalangan', ...$payload],
    );
});

it('D-854: Kirim membuat satu pesan DIPINDAHKAN ke jadwal baru dengan alasan; kaitan menunjuk pendaftaran pengganti', function () {
    ($this->move)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertCreated();

    $replacement = Appointment::query()->where('rescheduled_from_appointment_id', $this->old->id)->sole();
    $link = AppointmentWhatsappMessage::query()->sole();
    expect($link->appointment_id)->toBe($replacement->id)->and($link->type)->toBe(AppointmentWhatsappType::Rescheduled)
        ->and($link->reason)->toBe('Dokter berhalangan')->and($link->requested_by_user_id)->toBe($this->scenario->assistant->id)
        ->and($link->appointment_session_id)->toBe($this->target->id);
    $message = TriggerData::jobs()->sole()->message;
    expect($message)->toContain('DIPINDAHKAN ke')->toContain('10.00')->toContain('Alasan: Dokter berhalangan.')
        ->and(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE]);
});

it('B6, D-849: pindah jadwal petugas menghasilkan tepat satu pesan Rescheduled dan nol pesan Approved', function () {
    ($this->move)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertCreated();

    expect(AppointmentWhatsappMessage::query()->where('type', AppointmentWhatsappType::Rescheduled)->count())->toBe(1)
        ->and(AppointmentWhatsappMessage::query()->where('type', AppointmentWhatsappType::Approved)->count())->toBe(0)
        ->and(TriggerData::jobs()->count())->toBe(1);
});

it('D-846: Jangan kirim tidak membuat pesan; pemindahan dan notifikasi in-app tetap', function () {
    ($this->move)(['whatsapp_send' => false])->assertCreated();

    expect($this->old->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    Queue::assertNothingPushed();
    Notification::assertSentTo($this->scenario->account, AppointmentRescheduled::class);
});

it('D-855: anggota ber-HP tanpa pilihan penerima ditolak 422 dan tidak ada yang dipindahkan', function () {
    ($this->move)(['whatsapp_send' => true])->assertUnprocessable()->assertJsonValidationErrors('whatsapp_recipient');

    expect($this->old->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(Appointment::query()->where('rescheduled_from_appointment_id', $this->old->id)->exists())->toBeFalse();
    Queue::assertNothingPushed();
});

it('D-846: whatsapp_send wajib pada pindah jadwal oleh petugas', function () {
    ($this->move)([])->assertUnprocessable()->assertJsonValidationErrors('whatsapp_send');

    expect($this->old->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('kapasitas sesi tujuan penuh (galat yang ada) tidak membuat job dan tidak memindahkan', function () {
    $this->target->update(['capacity' => 1]);
    TriggerData::ani($this->scenario, AppointmentStatus::Registered, $this->target);

    ($this->move)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertUnprocessable();

    expect($this->old->refresh()->status)->toBe(AppointmentStatus::Registered);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('ubah jadwal oleh pasien sendiri tidak membuat pesan WhatsApp', function () {
    $mine = Appointment::factory()->registered()->create([
        'patient_id' => $this->scenario->patient->id, 'appointment_session_id' => TriggerData::laterSession($this->scenario, '2036-11-12 03:00:00', '2036-11-12 03:30:00')->id,
        'created_by_user_id' => $this->scenario->account->id,
    ]);
    $target = TriggerData::laterSession($this->scenario, '2036-11-13 03:00:00', '2036-11-13 03:30:00');

    TriggerData::consent($this->scenario->account)->assignRole('patient');
    $this->actingAs($this->scenario->account)->post(route('patient.appointments.reschedule', $mine), ['appointment_session_id' => $target->id])->assertSessionHasNoErrors();

    expect(Appointment::query()->where('rescheduled_from_appointment_id', $mine->id)->exists())->toBeTrue();
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('B1: jalur petugas tanpa pilihan adalah kesalahan program (LogicException)', function () {
    expect(fn () => app(RescheduleAppointment::class)->handle($this->old, $this->scenario->assistant, $this->target, byStaff: true, reason: 'Alasan'))
        ->toThrow(LogicException::class);
    expect($this->old->refresh()->status)->toBe(AppointmentStatus::Registered);
});
