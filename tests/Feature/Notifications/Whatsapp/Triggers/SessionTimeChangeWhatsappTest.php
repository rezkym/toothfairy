<?php

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Notifications\SessionChanged;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.P, domains/09-notifications/spec.md §4.4 dan §6, D-850 (ubah jam/tanggal sesi memberi pesan DIPINDAHKAN kepada pemakai kuota, sama
| dengan penerima SessionChanged, D-639), D-856 (whatsapp_send wajib bila jam berubah dan ada terdampak). Batal sesi bukan bagian paket ini.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->session = $this->scenario->session;
    $this->budi = $this->scenario->appointment;
    $this->ani = TriggerData::ani($this->scenario);
    $this->joko = TriggerData::joko($this->scenario);
    $this->update = fn (array $payload) => $this->actingAs($this->scenario->assistant)->patch(route('staff.sessions.update', $this->session), $payload);
    $this->newTime = ['start_time' => '10:00', 'end_time' => '10:30'];
});

it('D-850: ubah jam dengan Kirim membuat pesan DIPINDAHKAN untuk setiap pemakai kuota, dengan jadwal baru', function () {
    ($this->update)([...$this->newTime, 'whatsapp_send' => true, 'whatsapp_recipients' => [(string) $this->budi->id => 'member']])->assertSessionHasNoErrors();

    $links = AppointmentWhatsappMessage::query()->orderBy('id')->get();
    expect($links->pluck('type')->unique()->all())->toBe([AppointmentWhatsappType::Rescheduled])
        ->and($links->pluck('appointment_id')->unique()->sort()->values()->all())->toBe(collect([$this->budi, $this->ani, $this->joko])->pluck('id')->sort()->values()->all())
        ->and($links->pluck('requested_by_user_id')->unique()->all())->toBe([$this->scenario->assistant->id])
        ->and($links->pluck('session_starts_at')->first()->format('Y-m-d H:i:s'))->toBe('2036-11-10 03:00:00')
        ->and(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE, TriggerData::ANI_PHONE, TriggerData::JOKO_PHONE]);
    expect(TriggerData::jobs()->first()->message)->toContain('DIPINDAHKAN ke')->toContain('10.00')->toContain('10.30');
    Notification::assertSentTo($this->scenario->account, SessionChanged::class);
});

it('D-639: pendaftaran Tidak Hadir dan Dibatalkan bukan pemakai kuota dan tidak dikirimi pesan', function () {
    TriggerData::ani($this->scenario, AppointmentStatus::NoShow);
    TriggerData::ani($this->scenario, AppointmentStatus::Cancelled);

    ($this->update)([...$this->newTime, 'whatsapp_send' => true, 'whatsapp_recipients' => [(string) $this->budi->id => 'member']])->assertSessionHasNoErrors();

    expect(TriggerData::jobs()->count())->toBe(3);
});

it('D-850: pasien yang dikecualikan tidak dikirimi pesan; id kecuali yang bukan pasien terdampak diabaikan', function () {
    ($this->update)([
        ...$this->newTime, 'whatsapp_send' => true, 'whatsapp_excluded_ids' => [$this->joko->id, 999999],
        'whatsapp_recipients' => [(string) $this->budi->id => 'member'],
    ])->assertSessionHasNoErrors();

    expect(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE, TriggerData::ANI_PHONE]);
});

it('D-854: whatsapp_reason terisi menjadi baris Alasan dan tersimpan di kaitan; kosong tidak ada baris Alasan', function (?string $reason, bool $hasLine) {
    ($this->update)([
        ...$this->newTime, 'whatsapp_send' => true, 'whatsapp_reason' => $reason, 'whatsapp_recipients' => [(string) $this->budi->id => 'member'],
    ])->assertSessionHasNoErrors();

    $messages = TriggerData::jobs()->map->message;
    expect($messages->every(fn (string $message): bool => str_contains($message, 'Alasan: Dokter datang terlambat.') === $hasLine))->toBeTrue()
        ->and(AppointmentWhatsappMessage::query()->pluck('reason')->unique()->all())->toBe([$reason]);
})->with([
    'terisi' => ['Dokter datang terlambat', true],
    'kosong' => [null, false],
]);

it('D-856: ubah jam saat ada pendaftaran terdampak tanpa whatsapp_send ditolak 422 dan sesi tidak berubah', function () {
    $before = $this->session->refresh()->getRawOriginal();

    ($this->update)($this->newTime)->assertSessionHasErrors(['whatsapp_send' => 'Pilih Kirim atau Jangan kirim untuk pesan WhatsApp.']);

    expect($this->session->refresh()->getRawOriginal())->toBe($before);
    Queue::assertNothingPushed();
    Notification::assertNothingSent();
});

it('D-856: ubah jam dengan Jangan kirim berjalan tanpa pesan; pemberitahuan in-app tetap', function () {
    ($this->update)([...$this->newTime, 'whatsapp_send' => false])->assertSessionHasNoErrors();

    expect($this->session->refresh()->starts_at->format('H:i'))->toBe('03:00');
    Queue::assertNothingPushed();
    Notification::assertSentTo($this->scenario->account, SessionChanged::class);
});

it('D-856: sesi tanpa pendaftaran terdampak tidak mewajibkan whatsapp_send', function () {
    $empty = TriggerData::laterSession($this->scenario, '2036-11-10 05:00:00', '2036-11-10 05:30:00');

    $this->actingAs($this->scenario->assistant)->patch(route('staff.sessions.update', $empty), ['start_time' => '13:00', 'end_time' => '13:30'])
        ->assertSessionHasNoErrors();

    expect($empty->refresh()->starts_at->format('H:i'))->toBe('06:00');
    Queue::assertNothingPushed();
});

it('D-856: ubah kuota saja tanpa field berhasil dan tidak membuat pesan', function () {
    ($this->update)(['capacity' => 8])->assertSessionHasNoErrors();

    expect($this->session->refresh()->capacity)->toBe(8);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('B7: ubah status saja (bukan Dibatalkan) tidak mewajibkan field dan tidak mengirim pesan', function () {
    ($this->update)(['state' => 'closed'])->assertSessionHasNoErrors();

    expect($this->session->refresh()->state)->toBe(SessionState::Closed);
    Queue::assertNothingPushed();
});

it('perubahan yang ditolak karena bentrok jam dokter tidak membuat pesan', function () {
    TriggerData::laterSession($this->scenario, '2036-11-10 03:00:00', '2036-11-10 03:30:00');
    $before = $this->session->refresh()->getRawOriginal();

    ($this->update)([...$this->newTime, 'whatsapp_send' => true, 'whatsapp_recipients' => [(string) $this->budi->id => 'member']])->assertSessionHasErrors();

    expect($this->session->refresh()->getRawOriginal())->toBe($before);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('D-855: anggota ber-HP tanpa pilihan penerima ditolak 422 pada whatsapp_recipient dan sesi tidak berubah', function () {
    $before = $this->session->refresh()->getRawOriginal();

    ($this->update)([...$this->newTime, 'whatsapp_send' => true])->assertSessionHasErrors('whatsapp_recipient');

    expect($this->session->refresh()->getRawOriginal())->toBe($before);
    Queue::assertNothingPushed();
    expect(AppointmentSession::query()->count())->toBe(1);
});

it('D-846: whatsapp_reason lebih dari 255 karakter dan pilihan penerima tidak dikenal ditolak', function (array $extra, string $key) {
    ($this->update)([...$this->newTime, 'whatsapp_send' => true, ...$extra])->assertSessionHasErrors($key);

    Queue::assertNothingPushed();
})->with([
    'alasan terlalu panjang' => [['whatsapp_reason' => str_repeat('a', 256)], 'whatsapp_reason'],
    'pilihan tidak dikenal' => [['whatsapp_recipients' => ['1' => 'semua']], 'whatsapp_recipients.1'],
]);
