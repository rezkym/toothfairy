<?php

use App\Actions\Appointments\CancelAppointment;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Models\Appointment;
use App\Models\AppointmentWhatsappMessage;
use App\Notifications\AppointmentCancelledByStaff;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/* PK-44.P, domains/09-notifications/spec.md §4.4 dan §6 (DIBATALKAN oleh petugas), D-846; pembatalan pasien sendiri tidak mengirim (§4.4 butir 7). */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->appointment = $this->scenario->appointment;
    $this->cancel = fn (array $payload) => $this->actingAs($this->scenario->assistant)
        ->postJson(route('staff.appointments.cancel', $this->appointment), $payload);
});

it('D-854: Kirim membuat pesan DIBATALKAN oleh petugas dengan alasan, tercatat di kaitan', function () {
    ($this->cancel)(['cancellation_reason' => 'Dokter berhalangan', 'whatsapp_send' => true, 'whatsapp_recipient' => 'member_and_account'])->assertRedirect();

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE, WhatsappScenario::ACCOUNT_PHONE]);
    $link = AppointmentWhatsappMessage::query()->orderBy('id')->first();
    expect($link->type)->toBe(AppointmentWhatsappType::CancelledByStaff)->and($link->reason)->toBe('Dokter berhalangan')
        ->and($link->requested_by_user_id)->toBe($this->scenario->assistant->id);
    expect(TriggerData::jobs()->first()->message)->toContain('DIBATALKAN oleh petugas')->toContain('Alasan: Dokter berhalangan.');
});

it('D-846: Jangan kirim tidak membuat pesan; pembatalan dan notifikasi in-app tetap', function () {
    ($this->cancel)(['cancellation_reason' => 'Dokter berhalangan', 'whatsapp_send' => false])->assertRedirect();

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    Queue::assertNothingPushed();
    Notification::assertSentTo($this->scenario->account, AppointmentCancelledByStaff::class);
});

it('D-855: anggota ber-HP tanpa pilihan penerima ditolak 422 dan pendaftaran tetap Terdaftar', function () {
    ($this->cancel)(['cancellation_reason' => 'Dokter berhalangan', 'whatsapp_send' => true])->assertUnprocessable()->assertJsonValidationErrors('whatsapp_recipient');

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
    Queue::assertNothingPushed();
});

it('D-846: whatsapp_send wajib pada pembatalan oleh petugas', function () {
    ($this->cancel)(['cancellation_reason' => 'Dokter berhalangan'])->assertUnprocessable()->assertJsonValidationErrors('whatsapp_send');

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('pembatalan oleh pasien sendiri (rute pasien) tidak membuat pesan WhatsApp', function () {
    $later = TriggerData::laterSession($this->scenario, '2036-11-12 03:00:00', '2036-11-12 03:30:00');
    $mine = Appointment::factory()->registered()->create([
        'patient_id' => $this->scenario->patient->id, 'appointment_session_id' => $later->id, 'created_by_user_id' => $this->scenario->account->id,
    ]);

    TriggerData::consent($this->scenario->account)->assignRole('patient');
    $this->actingAs($this->scenario->account)->post(route('patient.appointments.cancel', $mine))->assertSessionHasNoErrors();

    expect($mine->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('B1: jalur petugas tanpa pilihan adalah kesalahan program (LogicException), jalur pasien dengan pilihan juga', function () {
    $assistant = $this->scenario->assistant;

    expect(fn () => app(CancelAppointment::class)->handle($this->appointment, $assistant, ['by_staff' => true, 'cancellation_reason' => 'Alasan']))
        ->toThrow(LogicException::class);
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
    expect(fn () => app(CancelAppointment::class)->handle($this->appointment, $this->scenario->account, ['by_staff' => false, 'cancellation_reason' => null], new WhatsappSendChoice(false, null)))
        ->toThrow(LogicException::class);
});
