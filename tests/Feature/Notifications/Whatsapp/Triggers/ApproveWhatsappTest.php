<?php

use App\Actions\Appointments\ApproveAppointment;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappRecipientChoice;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\Appointment;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Patient;
use App\Notifications\AppointmentApproved;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.P, domains/09-notifications/spec.md §4.4 butir 3 dan 8, D-846, D-849, D-855; tests.md §3.2 (Pop-up petugas, Penerima).
| Setujui satu pendaftaran: pilihan Kirim ikut ke route yang ada; pesan dibuat di transaksi aksi dan job terdaftar sesudah commit.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->appointment = TriggerData::asPending($this->scenario);
    $this->approve = fn (array $payload, ?Appointment $appointment = null) => $this->actingAs($this->scenario->assistant)
        ->postJson(route('staff.appointments.approve', $appointment ?? $this->appointment), $payload);
});

it('D-846: Kirim membuat satu pesan DISETUJUI ke nomor anggota, tercatat atas nama petugas peminta', function () {
    ($this->approve)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertSuccessful();

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE]);
    $link = AppointmentWhatsappMessage::query()->sole();
    expect($link->type)->toBe(AppointmentWhatsappType::Approved)
        ->and($link->appointment_id)->toBe($this->appointment->id)
        ->and($link->requested_by_user_id)->toBe($this->scenario->assistant->id)
        ->and($link->reason)->toBeNull();
    $message = TriggerData::jobs()->sole()->message;
    expect($message)->toContain('DISETUJUI')->toContain('Budi Santoso');
});

it('D-846: Jangan kirim tidak membuat pesan, pendaftaran tetap disetujui, notifikasi in-app untuk pemilik akun tetap dibuat', function () {
    ($this->approve)(['whatsapp_send' => false])->assertSuccessful();

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
    Notification::assertSentTo($this->scenario->account, AppointmentApproved::class);
});

it('D-855, D-667: anggota ber-HP tanpa pilihan penerima ditolak 422 pada whatsapp_recipient; pendaftaran tetap Menunggu', function () {
    ($this->approve)(['whatsapp_send' => true])->assertUnprocessable()
        ->assertJsonValidationErrors(['whatsapp_recipient' => 'Pilih penerima pesan WhatsApp untuk Budi Santoso.']);

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($this->appointment->queue_number)->toBeNull();
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
    Notification::assertNothingSent();
});

it('D-659, D-667: pilihan "member" mengirim satu pesan, "member_and_account" dua pesan', function (string $choice, array $phones) {
    ($this->approve)(['whatsapp_send' => true, 'whatsapp_recipient' => $choice])->assertSuccessful();

    expect(TriggerData::phones())->toBe($phones);
})->with([
    'anggota saja' => ['member', [WhatsappScenario::MEMBER_PHONE]],
    'anggota dan akun induk' => ['member_and_account', [WhatsappScenario::ACCOUNT_PHONE, WhatsappScenario::MEMBER_PHONE]],
]);

it('D-846: whatsapp_recipient di luar daftar pilihan ditolak 422 tanpa perubahan', function () {
    ($this->approve)(['whatsapp_send' => true, 'whatsapp_recipient' => 'semua'])->assertUnprocessable()->assertJsonValidationErrors('whatsapp_recipient');

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
    Queue::assertNothingPushed();
});

it('D-667: pasien tanpa akun dikirimi pesan ke HP pasien; pilihan penerima diabaikan', function () {
    $ani = TriggerData::ani($this->scenario, AppointmentStatus::PendingApproval);

    ($this->approve)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member'], $ani)->assertSuccessful();

    expect(TriggerData::phones())->toBe([TriggerData::ANI_PHONE]);
    expect(AppointmentWhatsappMessage::query()->sole()->appointment_id)->toBe($ani->id);
});

it('D-667: pasien Diri sendiri dikirimi pesan ke HP akun', function () {
    $joko = TriggerData::joko($this->scenario, AppointmentStatus::PendingApproval);

    ($this->approve)(['whatsapp_send' => true], $joko)->assertSuccessful();

    expect(TriggerData::phones())->toBe([TriggerData::JOKO_PHONE]);
});

it('D-667: anggota tanpa HP dikirimi pesan ke akun induk tanpa pilihan', function () {
    $dewi = TriggerData::memberWithoutPhone($this->scenario, AppointmentStatus::PendingApproval);

    ($this->approve)(['whatsapp_send' => true], $dewi)->assertSuccessful();

    expect(TriggerData::phones())->toBe([WhatsappScenario::ACCOUNT_PHONE]);
});

it('D-846: whatsapp_send wajib; tanpa field aksi ditolak 422 dengan teks petugas', function (array $payload) {
    ($this->approve)($payload)->assertUnprocessable()
        ->assertJsonValidationErrors(['whatsapp_send' => 'Pilih Kirim atau Jangan kirim untuk pesan WhatsApp.']);

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
    Queue::assertNothingPushed();
})->with([
    'tanpa field' => [[]],
    'null' => [['whatsapp_send' => null]],
    'bukan boolean' => [['whatsapp_send' => 'mungkin']],
]);

it('D-849: setujui pengganti ubah jadwal pasien mengirim satu pesan DISETUJUI untuk pengganti, tidak untuk pendaftaran asal', function () {
    $original = $this->scenario->appointment;
    $original->forceFill(['status' => AppointmentStatus::Registered, 'queue_number' => 1, 'sort_order' => 1])->save();
    $second = TriggerData::laterSession($this->scenario);
    $replacement = Appointment::factory()->pendingApproval()->create([
        'patient_id' => $this->scenario->patient->id, 'appointment_session_id' => $second->id,
        'created_by_user_id' => $this->scenario->account->id, 'rescheduled_from_appointment_id' => $original->id,
    ]);

    ($this->approve)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member'], $replacement)->assertSuccessful();

    expect($original->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($replacement->refresh()->status)->toBe(AppointmentStatus::Registered);
    $link = AppointmentWhatsappMessage::query()->sole();
    expect($link->appointment_id)->toBe($replacement->id)->and($link->type)->toBe(AppointmentWhatsappType::Approved)
        ->and(TriggerData::jobs()->sole()->message)->toContain('10.00');
});

it('D-842: job baru terdaftar sesudah commit transaksi luar, dan dibuang bila transaksi luar dibatalkan', function () {
    $choice = new WhatsappSendChoice(true, WhatsappRecipientChoice::Member);

    DB::beginTransaction();
    app(ApproveAppointment::class)->handle($this->appointment, $this->scenario->assistant, $choice);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 1);
    DB::commit();

    Queue::assertPushed(SendAppointmentWhatsapp::class, 1);
});

it('D-842: transaksi luar yang dibatalkan tidak mengirim dan tidak meninggalkan kaitan', function () {
    DB::beginTransaction();
    app(ApproveAppointment::class)->handle($this->appointment, $this->scenario->assistant, new WhatsappSendChoice(true, WhatsappRecipientChoice::Member));
    DB::rollBack();

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
});

it('permintaan kedua pada pendaftaran yang sama gagal transisi dan tidak mengirim pesan kedua', function () {
    ($this->approve)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertSuccessful();
    ($this->approve)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertUnprocessable();

    Queue::assertPushed(SendAppointmentWhatsapp::class, 1);
    $this->assertDatabaseCount('appointment_whatsapp_messages', 1);
});

it('Action menolak pemanggil yang tidak memberi pilihan: parameter WhatsappSendChoice wajib', function () {
    expect(fn () => app(ApproveAppointment::class)->handle($this->appointment, $this->scenario->assistant))->toThrow(ArgumentCountError::class);
});

it('D-846: pasien lain tidak terpengaruh; satu aksi hanya membuat pesan untuk pendaftaran yang disetujui', function () {
    $other = Patient::factory()->create(['account_user_id' => null, 'name' => 'Ani Lestari', 'phone' => TriggerData::ANI_PHONE]);
    Appointment::factory()->pendingApproval()->create(['patient_id' => $other->id, 'appointment_session_id' => $this->scenario->session->id, 'created_by_user_id' => $this->scenario->assistant->id]);

    ($this->approve)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertSuccessful();

    expect(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE]);
});
