<?php

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappRecipientRole;
use App\Models\AppointmentWhatsappMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/* PK-44.P, domains/09-notifications/spec.md §4.4 butir 6 (kiriman otomatis tanpa pop-up), §6 (DIBATALKAN otomatis), D-480, D-667. */
beforeEach(function () {
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
});

it('batal otomatis mengirim pesan DIBATALKAN otomatis untuk setiap pendaftaran batal, termasuk pasien tanpa akun; requested_by kosong', function () {
    $budi = TriggerData::asPending($this->scenario);
    $ani = TriggerData::ani($this->scenario, AppointmentStatus::PendingApproval);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 03:00:00', 'UTC'));

    Artisan::call('app:cancel-undecided-appointments');

    expect($budi->refresh()->status)->toBe(AppointmentStatus::Cancelled)->and($ani->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    $links = AppointmentWhatsappMessage::query()->orderBy('id')->get();
    expect($links)->toHaveCount(3)
        ->and($links->pluck('type')->unique()->all())->toBe([AppointmentWhatsappType::CancelledBySystem])
        ->and($links->pluck('requested_by_user_id')->unique()->all())->toBe([null])
        ->and($links->pluck('reason')->unique()->all())->toBe([null])
        ->and($links->where('appointment_id', $ani->id)->pluck('recipient_role')->all())->toBe([WhatsappRecipientRole::Patient])
        ->and(TriggerData::phones())->toBe([WhatsappScenario::ACCOUNT_PHONE, WhatsappScenario::MEMBER_PHONE, TriggerData::ANI_PHONE]);
    expect(TriggerData::jobs()->first()->message)->toContain('DIBATALKAN karena belum disetujui');
});

it('D-667: anggota ber-HP pada kiriman otomatis dikirimi dua pesan, anggota dan akun induk, tanpa pilihan petugas', function () {
    TriggerData::asPending($this->scenario);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 03:00:00', 'UTC'));

    Artisan::call('app:cancel-undecided-appointments');

    expect(AppointmentWhatsappMessage::query()->orderBy('id')->pluck('recipient_role')->all())
        ->toBe([WhatsappRecipientRole::Patient, WhatsappRecipientRole::Account]);
});

it('batal otomatis tidak mengirim apa pun untuk pendaftaran yang sudah diputuskan atau sesi yang belum selesai', function () {
    TriggerData::ani($this->scenario, AppointmentStatus::Registered);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 03:00:00', 'UTC'));
    Artisan::call('app:cancel-undecided-appointments');

    TriggerData::ani($this->scenario, AppointmentStatus::PendingApproval, TriggerData::laterSession($this->scenario, '2036-11-10 05:00:00', '2036-11-10 05:30:00'));
    Artisan::call('app:cancel-undecided-appointments');

    Queue::assertNothingPushed();
});

it('penandaan Terlambat otomatis tidak mengirim pesan WhatsApp', function () {
    $this->scenario->doctor->update(['late_after_minutes' => 15]);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 02:20:00', 'UTC'));

    Artisan::call('app:mark-late-appointments');

    expect($this->scenario->appointment->refresh()->status)->toBe(AppointmentStatus::Late);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});
