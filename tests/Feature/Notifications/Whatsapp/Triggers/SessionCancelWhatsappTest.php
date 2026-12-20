<?php

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Patient;
use App\Notifications\AppointmentCancelledWithSession;
use App\Notifications\SessionChanged;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-28W, domains/09-notifications/spec.md §4.4 butir 3 dan 7, §4.6 butir 6 (teks DIBATALKAN karena sesi dibatalkan), §4.10, D-857 (pop-up batal sesi,
| jadwal sebelum simpanan), D-855 (anggota ber-HP butuh pilihan penerima), D-856 (whatsapp_send wajib), D-646 (alasan website tetap). Hak akses sama dengan
| staff.sessions.update (AppointmentSessionPolicy::update: 404 di luar lingkup cabang, SessionWhatsappRecipientPreviewTest).
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
    $this->scenario->branch->update(['contact_phone' => '0751 123456']);
    TriggerData::consent($this->scenario->assistant);
    $this->session = $this->scenario->session;
    $this->budi = $this->scenario->appointment;
    $this->ani = TriggerData::ani($this->scenario);
    $this->joko = TriggerData::joko($this->scenario);
    $this->update = fn (array $payload) => $this->actingAs($this->scenario->assistant)->patch(route('staff.sessions.update', $this->session), $payload);
    $this->budiMember = ['whatsapp_recipients' => [(string) $this->budi->id => 'member']];
    $this->expected = fn (string $name, string $schedule, string $reasonLine = '') => implode("\n", [
        '[Klinik Gigi Dr. Edrizal]',
        "Pendaftaran atas nama {$name}",
        'DIBATALKAN karena sesi dibatalkan',
        'Senin, 10 November 2036',
        "pukul {$schedule}, drg. Sari, Cabang Padang.",
    ]).($reasonLine === '' ? '' : "\n{$reasonLine}")."\n\nLihat rinciannya di website klinik\natau hubungi 0751 123456.";
});

it('D-857: batal sesi dengan Kirim membuat satu pesan DIBATALKAN karena sesi dibatalkan per nomor tujuan dengan teks §4.6 dan alasan; alasan website tetap', function () {
    ($this->update)([
        'state' => 'cancelled', 'whatsapp_send' => true, 'whatsapp_reason' => 'Dokter berhalangan hadir', ...$this->budiMember,
    ])->assertSessionHasNoErrors();

    expect($this->session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE, TriggerData::ANI_PHONE, TriggerData::JOKO_PHONE]);
    $links = AppointmentWhatsappMessage::query()->orderBy('id')->get();
    expect($links->pluck('type')->unique()->all())->toBe([AppointmentWhatsappType::CancelledWithSession])
        ->and($links->pluck('reason')->unique()->all())->toBe(['Dokter berhalangan hadir'])
        ->and($links->pluck('requested_by_user_id')->unique()->all())->toBe([$this->scenario->assistant->id])
        ->and($links->pluck('appointment_status')->unique()->all())->toBe([AppointmentStatus::Cancelled]);
    $byPhone = TriggerData::jobs()->keyBy(fn ($job): string => $job->phone);
    expect($byPhone[TriggerData::ANI_PHONE]->message)->toBe(($this->expected)('Ani Lestari', '09.00–09.30', 'Alasan: Dokter berhalangan hadir.'))
        ->and($byPhone[WhatsappScenario::MEMBER_PHONE]->message)->toBe(($this->expected)('Budi Santoso', '09.00–09.30', 'Alasan: Dokter berhalangan hadir.'));
    foreach ([$this->budi, $this->ani, $this->joko] as $appointment) {
        expect($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)
            ->and($appointment->cancellation_reason)->toBe('Sesi dibatalkan oleh klinik.');
    }
    Notification::assertSentTo($this->scenario->account, AppointmentCancelledWithSession::class);
});

it('D-568: tanpa alasan pesan tanpa baris Alasan dan reason kaitan null', function (?string $reason) {
    ($this->update)(['state' => 'cancelled', 'whatsapp_send' => true, 'whatsapp_reason' => $reason, ...$this->budiMember])->assertSessionHasNoErrors();

    expect(TriggerData::jobs()->pluck('message')->every(fn (string $message): bool => ! str_contains($message, 'Alasan')))->toBeTrue()
        ->and(TriggerData::jobs()->first()->message)->toBe(($this->expected)('Budi Santoso', '09.00–09.30'))
        ->and(AppointmentWhatsappMessage::query()->pluck('reason')->unique()->all())->toBe([null]);
})->with(['kosong' => [null], 'spasi saja' => ['   ']]);

it('D-567: pasien yang dikecualikan tidak dikirimi pesan, tetapi notifikasi website tetap dibuat dan pendaftarannya tetap batal', function () {
    ($this->update)([
        'state' => 'cancelled', 'whatsapp_send' => true, 'whatsapp_excluded_ids' => [$this->joko->id], ...$this->budiMember,
    ])->assertSessionHasNoErrors();

    expect(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE, TriggerData::ANI_PHONE])
        ->and($this->joko->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    Notification::assertSentTo($this->scenario->account, AppointmentCancelledWithSession::class);
    Notification::assertSentTo($this->joko->patient->accountUser, AppointmentCancelledWithSession::class);
});

it('D-567: semua pasien dikecualikan = tidak ada pesan dan sesi tetap batal', function () {
    ($this->update)([
        'state' => 'cancelled', 'whatsapp_send' => true, 'whatsapp_excluded_ids' => [$this->budi->id, $this->ani->id, $this->joko->id], ...$this->budiMember,
    ])->assertSessionHasNoErrors();

    expect($this->session->refresh()->state)->toBe(SessionState::Cancelled);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('D-846: Jangan kirim tidak membuat pesan; sesi dan pendaftaran tetap batal dan notifikasi website tetap', function () {
    ($this->update)(['state' => 'cancelled', 'whatsapp_send' => false])->assertSessionHasNoErrors();

    expect($this->session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and($this->budi->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
    Notification::assertSentTo($this->scenario->account, AppointmentCancelledWithSession::class);
});

it('01-auth-account/spec.md §4: pasien tanpa akun ber-HP dikirimi pesan; pasien tanpa nomor sama sekali tidak', function () {
    $noNumber = Appointment::factory()->registered()->create([
        'patient_id' => Patient::factory()->create(['account_user_id' => null, 'name' => 'Tanpa Nomor', 'phone' => null])->id,
        'appointment_session_id' => $this->session->id, 'created_by_user_id' => $this->scenario->assistant->id, 'queue_number' => 9, 'sort_order' => 9,
    ]);

    ($this->update)(['state' => 'cancelled', 'whatsapp_send' => true, ...$this->budiMember])->assertSessionHasNoErrors();

    expect(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE, TriggerData::ANI_PHONE, TriggerData::JOKO_PHONE])
        ->and($noNumber->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(AppointmentWhatsappMessage::query()->where('appointment_id', $noNumber->id)->exists())->toBeFalse();
});

it('D-855: anggota ber-HP: member = satu pesan, member_and_account = dua pesan', function (string $choice, array $phones) {
    ($this->update)([
        'state' => 'cancelled', 'whatsapp_send' => true, 'whatsapp_excluded_ids' => [$this->ani->id, $this->joko->id],
        'whatsapp_recipients' => [(string) $this->budi->id => $choice],
    ])->assertSessionHasNoErrors();

    expect(TriggerData::phones())->toBe($phones);
})->with([
    'member' => ['member', [WhatsappScenario::MEMBER_PHONE]],
    'member_and_account' => ['member_and_account', [WhatsappScenario::MEMBER_PHONE, WhatsappScenario::ACCOUNT_PHONE]],
]);

it('D-855: anggota ber-HP tanpa pilihan penerima ditolak pada whatsapp_recipient dan tidak ada yang tersimpan', function () {
    ($this->update)(['state' => 'cancelled', 'whatsapp_send' => true])->assertSessionHasErrors('whatsapp_recipient');

    expect($this->session->refresh()->state)->toBe(SessionState::Open)
        ->and($this->budi->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($this->ani->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($this->session->queue_version)->toBe(0);
    Queue::assertNothingPushed();
    Notification::assertNothingSent();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('D-857, §4.10 butir 2: jam dan status diubah bersamaan = hanya pesan batal sesi yang menyebut jam lama, tanpa DIPINDAHKAN', function () {
    ($this->update)([
        'state' => 'cancelled', 'start_time' => '10:00', 'end_time' => '10:30', 'whatsapp_send' => true, 'whatsapp_reason' => 'Dokter berhalangan hadir', ...$this->budiMember,
    ])->assertSessionHasNoErrors();

    expect($this->session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and($this->session->starts_at->format('H:i'))->toBe('03:00');
    $links = AppointmentWhatsappMessage::query()->get();
    expect($links->pluck('type')->unique()->all())->toBe([AppointmentWhatsappType::CancelledWithSession])
        ->and($links->pluck('session_starts_at')->map->format('H:i')->unique()->all())->toBe(['02:00'])
        ->and($links->pluck('session_ends_at')->map->format('H:i')->unique()->all())->toBe(['02:30'])
        ->and(TriggerData::jobs()->pluck('message')->every(fn (string $message): bool => str_contains($message, 'pukul 09.00–09.30') && ! str_contains($message, '10.00')))->toBeTrue();
    Notification::assertSentTo($this->scenario->account, AppointmentCancelledWithSession::class);
    Notification::assertNotSentTo($this->scenario->account, SessionChanged::class);
});

it('D-856, D-857: batal sesi berpendaftaran aktif tanpa whatsapp_send ditolak pada whatsapp_send dan tidak ada yang tersimpan', function () {
    ($this->update)(['state' => 'cancelled'])->assertSessionHasErrors(['whatsapp_send' => 'Pilih Kirim atau Jangan kirim untuk pesan WhatsApp.']);

    expect($this->session->refresh()->state)->toBe(SessionState::Open)
        ->and($this->budi->refresh()->status)->toBe(AppointmentStatus::Registered);
    Queue::assertNothingPushed();
    Notification::assertNothingSent();
});

it('D-857: sesi kosong atau hanya berisi pendaftaran Selesai dibatalkan tanpa field whatsapp dan tanpa pesan', function (bool $withCompleted) {
    $session = TriggerData::laterSession($this->scenario, '2036-11-10 05:00:00', '2036-11-10 05:30:00');
    $completed = $withCompleted ? TriggerData::ani($this->scenario, AppointmentStatus::Completed, $session) : null;

    $this->actingAs($this->scenario->assistant)->patch(route('staff.sessions.update', $session), ['state' => 'cancelled'])->assertSessionHasNoErrors();

    expect($session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and($completed?->refresh()->status)->toBe($withCompleted ? AppointmentStatus::Completed : null);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
})->with(['kosong' => [false], 'hanya Selesai' => [true]]);

it('§4.10 butir 2: membuka kembali sesi Dibatalkan tidak membuat pesan dan tidak mewajibkan field', function () {
    $session = TriggerData::laterSession($this->scenario, '2036-11-10 05:00:00', '2036-11-10 05:30:00');
    $session->forceFill(['state' => SessionState::Cancelled])->save();
    TriggerData::ani($this->scenario, AppointmentStatus::Cancelled, $session);

    $this->actingAs($this->scenario->assistant)->patch(route('staff.sessions.update', $session), ['state' => 'open'])->assertSessionHasNoErrors();

    expect($session->refresh()->state)->toBe(SessionState::Open);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('petugas cabang lain mendapat 404 seperti update sesi dan tidak ada pesan (AppointmentSessionPolicy::update)', function () {
    $foreign = TriggerData::foreignAni();

    $this->actingAs($this->scenario->assistant)->patch(route('staff.sessions.update', $foreign->session), [
        'state' => 'cancelled', 'whatsapp_send' => true,
    ])->assertNotFound();

    expect($foreign->session->refresh()->state)->toBe(SessionState::Open)
        ->and($foreign->refresh()->status)->toBe(AppointmentStatus::Registered);
    Queue::assertNothingPushed();
});

it('§6: pasien Sedang Diperiksa menahan pembatalan; galat pada state, tidak ada pesan dan tidak ada yang tersimpan', function () {
    TriggerData::ani($this->scenario, AppointmentStatus::InService);

    ($this->update)(['state' => 'cancelled', 'whatsapp_send' => true, ...$this->budiMember])->assertSessionHasErrors('state');

    expect($this->session->refresh()->state)->toBe(SessionState::Open)
        ->and($this->budi->refresh()->status)->toBe(AppointmentStatus::Registered);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('D-846, D-568: whatsapp_reason 255 karakter diterima dan 256 karakter ditolak pada whatsapp_reason', function () {
    ($this->update)(['state' => 'cancelled', 'whatsapp_send' => true, 'whatsapp_reason' => str_repeat('a', 256), ...$this->budiMember])
        ->assertSessionHasErrors('whatsapp_reason');
    expect($this->session->refresh()->state)->toBe(SessionState::Open);
    Queue::assertNothingPushed();

    ($this->update)(['state' => 'cancelled', 'whatsapp_send' => true, 'whatsapp_reason' => str_repeat('a', 255), ...$this->budiMember])
        ->assertSessionHasNoErrors();
    expect($this->session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and(AppointmentWhatsappMessage::query()->first()->reason)->toBe(str_repeat('a', 255));
});
