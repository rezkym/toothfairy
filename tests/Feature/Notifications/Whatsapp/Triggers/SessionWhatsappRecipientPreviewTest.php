<?php

use App\Enums\AppointmentStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.P, D-853, D-850: pratinjau penerima untuk ubah jam (pemakai kuota) dan batal sesi (status yang dibatalkan bersama sesi, sumber yang sama
| dengan CancelSessionAppointments). Otorisasi sama dengan staff.sessions.update (AppointmentSessionPolicy::update: 403 tanpa izin, 404 di luar lingkup).
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->session = $this->scenario->session;
    $this->budi = $this->scenario->appointment;
    $this->pending = TriggerData::ani($this->scenario, AppointmentStatus::PendingApproval);
    $this->late = TriggerData::joko($this->scenario, AppointmentStatus::Late);
    $this->waiting = TriggerData::memberWithoutPhone($this->scenario, AppointmentStatus::Waiting);
    $this->noShow = TriggerData::ani($this->scenario, AppointmentStatus::NoShow);
    $this->cancelled = TriggerData::ani($this->scenario, AppointmentStatus::Cancelled);
    $this->preview = fn (string $change, ?User $user = null, ?int $sessionId = null) => $this->actingAs($user ?? $this->scenario->assistant)
        ->getJson(route('staff.sessions.whatsapp-recipients', ['session' => $sessionId ?? $this->session->id, 'change' => $change]));
    $this->ids = fn ($response): array => collect($response->json('recipients'))->pluck('appointment_id')->sort()->values()->all();
});

it('D-850: change=time memberi pemakai kuota (Terdaftar, Menunggu keputusan, Terlambat, Menunggu giliran), tanpa Tidak Hadir dan Dibatalkan', function () {
    $response = ($this->preview)('time')->assertOk();

    expect(($this->ids)($response))->toBe(collect([$this->budi, $this->pending, $this->late, $this->waiting])->pluck('id')->sort()->values()->all())
        ->and($response->json('not_found_count'))->toBe(0);
    $budi = collect($response->json('recipients'))->firstWhere('appointment_id', $this->budi->id);
    expect($budi)->toBe([
        'appointment_id' => $this->budi->id, 'patient_name' => 'Budi Santoso', 'needs_recipient_choice' => true,
        'numbers' => [
            ['role' => 'patient', 'phone' => WhatsappScenario::MEMBER_PHONE, 'account_name' => null],
            ['role' => 'account', 'phone' => WhatsappScenario::ACCOUNT_PHONE, 'account_name' => 'Siti Aminah'],
        ],
    ]);
});

it('D-850: change=cancel memberi status yang dibatalkan bersama sesi, sama dengan CancelSessionAppointments', function () {
    $inService = TriggerData::ani($this->scenario, AppointmentStatus::InService);

    $ids = ($this->ids)(($this->preview)('cancel')->assertOk());

    expect($ids)->toBe(collect([$this->budi, $this->pending, $this->late, $this->waiting])->pluck('id')->sort()->values()->all())
        ->and($ids)->not->toContain($inService->id)->not->toContain($this->noShow->id)->not->toContain($this->cancelled->id);
});

it('D-853: parameter change wajib bernilai time atau cancel', function (array $query) {
    $this->actingAs($this->scenario->assistant)->getJson(route('staff.sessions.whatsapp-recipients', ['session' => $this->session->id, ...$query]))
        ->assertUnprocessable()->assertJsonValidationErrors('change');
})->with([
    'tanpa change' => [[]],
    'nilai tidak dikenal' => [['change' => 'hapus']],
]);

it('D-853: sesi cabang lain memberi 404 seperti staff.sessions.update, id sesi hilang juga 404', function () {
    $foreignSession = TriggerData::foreignAni()->session;

    ($this->preview)('time', null, $foreignSession->id)->assertNotFound();
    ($this->preview)('time', null, $this->session->id + 1000)->assertNotFound();
    $this->actingAs($this->scenario->assistant)->patch(route('staff.sessions.update', $foreignSession), ['capacity' => 8])->assertNotFound();
});

it('D-853: pengguna tanpa izin schedules.manage mendapat 403 seperti staff.sessions.update', function () {
    $patient = TriggerData::consent(User::factory()->create());
    $patient->assignRole('patient');

    ($this->preview)('time', $patient)->assertForbidden();
    $this->actingAs($patient)->patch(route('staff.sessions.update', $this->session), ['capacity' => 8])->assertForbidden();
});

it('D-853: Superadmin dapat melihat pratinjau sesi cabang mana pun', function () {
    $superadmin = TriggerData::consent(User::factory()->create());
    $superadmin->assignRole('superadmin');

    expect(($this->ids)(($this->preview)('time', $superadmin)->assertOk()))->toContain($this->budi->id);
});

it('D-853, 04-security-privacy: tanpa NIK, alamat, nomor referensi, atau keluhan di respons', function () {
    $this->budi->patient->update(['nik' => '1371010101010001', 'address' => 'Jl. Rahasia No. 7 Padang']);
    $this->budi->update(['reference_number' => 'BK-20361110-0042']);

    $body = ($this->preview)('time')->assertOk()->getContent();

    expect($body)->not->toContain('1371010101010001')->not->toContain('Jl. Rahasia')->not->toContain('BK-20361110-0042')
        ->not->toContain('nik')->not->toContain('address')->not->toContain('reference_number')->not->toContain('complaint');
});

it('D-853: sesi tanpa pendaftaran terdampak memberi daftar kosong', function () {
    $empty = TriggerData::laterSession($this->scenario, '2036-11-10 05:00:00', '2036-11-10 05:30:00');

    ($this->preview)('time', null, $empty->id)->assertOk()->assertExactJson(['recipients' => [], 'not_found_count' => 0]);
});
