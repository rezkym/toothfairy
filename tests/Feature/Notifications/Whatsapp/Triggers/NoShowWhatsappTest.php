<?php

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Models\AppointmentWhatsappMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/* PK-44.P, domains/09-notifications/spec.md §4.4 dan §6 (TIDAK HADIR), D-846; 05-queue: Tandai Tidak Hadir dan Tidak Hadir terpilih. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->budi = $this->scenario->appointment;
    $this->noShow = fn (array $payload) => $this->actingAs($this->scenario->assistant)->postJson(route('staff.appointments.no-show', $this->budi), $payload);
    $this->noShowSelected = fn (array $payload) => $this->actingAs($this->scenario->assistant)->post(route('staff.appointments.no-show-selected'), $payload);
});

it('Kirim: satu pesan TIDAK HADIR ke nomor pilihan petugas, tercatat atas namanya, tanpa alasan', function () {
    ($this->noShow)(['whatsapp_send' => true, 'whatsapp_recipient' => 'member_and_account'])->assertSuccessful();

    expect($this->budi->refresh()->status)->toBe(AppointmentStatus::NoShow)
        ->and(TriggerData::phones())->toBe([WhatsappScenario::ACCOUNT_PHONE, WhatsappScenario::MEMBER_PHONE]);
    $link = AppointmentWhatsappMessage::query()->first();
    expect($link->type)->toBe(AppointmentWhatsappType::NoShow)->and($link->reason)->toBeNull()
        ->and($link->requested_by_user_id)->toBe($this->scenario->assistant->id)
        ->and(TriggerData::jobs()->first()->message)->toContain('TIDAK HADIR');
});

it('Jangan kirim: tanpa pesan, pasien tetap ditandai Tidak Hadir', function () {
    ($this->noShow)(['whatsapp_send' => false])->assertSuccessful();

    expect($this->budi->refresh()->status)->toBe(AppointmentStatus::NoShow);
    Queue::assertNothingPushed();
});

it('D-855: anggota ber-HP tanpa pilihan penerima ditolak 422 dan status tidak berubah; whatsapp_send wajib', function (array $payload, string $key) {
    ($this->noShow)($payload)->assertUnprocessable()->assertJsonValidationErrors($key);

    expect($this->budi->refresh()->status)->toBe(AppointmentStatus::Registered);
    Queue::assertNothingPushed();
})->with([
    'pilihan penerima kosong' => [['whatsapp_send' => true], 'whatsapp_recipient'],
    'whatsapp_send hilang' => [[], 'whatsapp_send'],
]);

it('Tidak Hadir terpilih: pengecualian dan pilihan per id dihormati; semua tetap ditandai', function () {
    $ani = TriggerData::ani($this->scenario);
    $joko = TriggerData::joko($this->scenario);

    ($this->noShowSelected)([
        'ids' => [$this->budi->id, $ani->id, $joko->id], 'whatsapp_send' => true,
        'whatsapp_excluded_ids' => [$joko->id], 'whatsapp_recipients' => [(string) $this->budi->id => 'member'],
    ])->assertSessionHasNoErrors();

    foreach ([$this->budi, $ani, $joko] as $appointment) {
        expect($appointment->refresh()->status)->toBe(AppointmentStatus::NoShow);
    }
    expect(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE, TriggerData::ANI_PHONE])
        ->and(AppointmentWhatsappMessage::query()->where('type', AppointmentWhatsappType::NoShow)->count())->toBe(2);
});

it('Tidak Hadir terpilih: Jangan kirim memberi nol pesan dan semua tetap ditandai', function () {
    $ani = TriggerData::ani($this->scenario);

    ($this->noShowSelected)(['ids' => [$this->budi->id, $ani->id], 'whatsapp_send' => false])->assertSessionHasNoErrors();

    expect($this->budi->refresh()->status)->toBe(AppointmentStatus::NoShow)->and($ani->refresh()->status)->toBe(AppointmentStatus::NoShow);
    Queue::assertNothingPushed();
});

it('D-855: Tidak Hadir terpilih melewati baris anggota ber-HP tanpa pilihan penerima; baris lain tetap diproses dan dikirimi', function () {
    $ani = TriggerData::ani($this->scenario);

    ($this->noShowSelected)(['ids' => [$this->budi->id, $ani->id], 'whatsapp_send' => true])->assertSessionHasNoErrors();

    expect($this->budi->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($ani->refresh()->status)->toBe(AppointmentStatus::NoShow)
        ->and(TriggerData::phones())->toBe([TriggerData::ANI_PHONE]);
});

it('D-846: id kecuali di luar ids ditolak 422 pada Tidak Hadir terpilih', function () {
    $ani = TriggerData::ani($this->scenario);

    ($this->noShowSelected)(['ids' => [$ani->id], 'whatsapp_send' => true, 'whatsapp_excluded_ids' => [$this->budi->id]])
        ->assertSessionHasErrors('whatsapp_excluded_ids.0');

    expect($ani->refresh()->status)->toBe(AppointmentStatus::Registered);
    Queue::assertNothingPushed();
});
