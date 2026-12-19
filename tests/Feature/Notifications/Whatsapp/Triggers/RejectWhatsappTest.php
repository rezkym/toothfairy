<?php

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Models\AppointmentWhatsappMessage;
use App\Notifications\AppointmentRejected;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/* PK-44.P, domains/09-notifications/spec.md §4.4 dan §4.6 butir 3, §6 (DITOLAK), D-846, D-854: alasan penolakan masuk pesan dan kaitan. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->appointment = TriggerData::asPending($this->scenario);
    $this->reject = fn (array $payload) => $this->actingAs($this->scenario->assistant)
        ->postJson(route('staff.appointments.reject', $this->appointment), $payload);
});

it('D-854: Kirim membuat pesan DITOLAK dengan baris Alasan, dan alasan tersimpan di baris kaitan', function () {
    ($this->reject)(['rejection_reason' => 'Dokter berhalangan', 'whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertSuccessful();

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Rejected);
    $link = AppointmentWhatsappMessage::query()->sole();
    expect($link->type)->toBe(AppointmentWhatsappType::Rejected)->and($link->reason)->toBe('Dokter berhalangan')
        ->and($link->requested_by_user_id)->toBe($this->scenario->assistant->id);
    $message = TriggerData::jobs()->sole()->message;
    expect($message)->toContain('DITOLAK')->toContain('Alasan: Dokter berhalangan.');
});

it('D-846: Jangan kirim tidak membuat pesan; penolakan dan notifikasi in-app tetap', function () {
    ($this->reject)(['rejection_reason' => 'Dokter berhalangan', 'whatsapp_send' => false])->assertSuccessful();

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Rejected);
    Queue::assertNothingPushed();
    Notification::assertSentTo($this->scenario->account, AppointmentRejected::class);
});

it('galat validasi alasan menolak seluruh aksi: tanpa job dan tanpa perubahan', function (array $payload, string $errorKey) {
    ($this->reject)($payload)->assertUnprocessable()->assertJsonValidationErrors($errorKey);

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
})->with([
    'alasan kosong' => [['rejection_reason' => '', 'whatsapp_send' => true, 'whatsapp_recipient' => 'member'], 'rejection_reason'],
    'whatsapp_send hilang' => [['rejection_reason' => 'Dokter berhalangan'], 'whatsapp_send'],
    'pilihan penerima kosong untuk anggota ber-HP' => [['rejection_reason' => 'Dokter berhalangan', 'whatsapp_send' => true], 'whatsapp_recipient'],
]);
