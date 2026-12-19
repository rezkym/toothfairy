<?php

use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use App\Support\ListPagination;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.P, D-853 (rute pratinjau penerima), 09-notifications/spec.md §4.4 butir 2 dan 4; jawaban G-4 dan G-5: pop-up memuat nama dan nomor
| tujuan utuh sebelum simpan. Hanya nama dan nomor (whitelist), tanpa NIK, alamat, nomor referensi, atau keluhan.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->budi = $this->scenario->appointment;
    $this->ani = TriggerData::ani($this->scenario);
    $this->joko = TriggerData::joko($this->scenario);
    $this->dewi = TriggerData::memberWithoutPhone($this->scenario);
    $this->preview = fn (array $ids, string $action = 'approve', ?User $user = null) => $this->actingAs($user ?? $this->scenario->assistant)
        ->postJson(route('staff.appointments.whatsapp-recipients'), ['ids' => $ids, 'action' => $action]);
});

it('D-853: bentuk JSON persis untuk empat profil (tanpa akun, Diri sendiri, anggota tanpa HP, anggota ber-HP)', function () {
    ($this->preview)([$this->budi->id, $this->ani->id, $this->joko->id, $this->dewi->id])->assertOk()->assertExactJson([
        'recipients' => [
            [
                'appointment_id' => $this->budi->id, 'patient_name' => 'Budi Santoso', 'needs_recipient_choice' => true,
                'numbers' => [
                    ['role' => 'patient', 'phone' => WhatsappScenario::MEMBER_PHONE, 'account_name' => null],
                    ['role' => 'account', 'phone' => WhatsappScenario::ACCOUNT_PHONE, 'account_name' => 'Siti Aminah'],
                ],
            ],
            [
                'appointment_id' => $this->ani->id, 'patient_name' => 'Ani Lestari', 'needs_recipient_choice' => false,
                'numbers' => [['role' => 'patient', 'phone' => TriggerData::ANI_PHONE, 'account_name' => null]],
            ],
            [
                'appointment_id' => $this->joko->id, 'patient_name' => 'Joko Widodo', 'needs_recipient_choice' => false,
                'numbers' => [['role' => 'account', 'phone' => TriggerData::JOKO_PHONE, 'account_name' => 'Joko Widodo']],
            ],
            [
                'appointment_id' => $this->dewi->id, 'patient_name' => 'Dewi Aminah', 'needs_recipient_choice' => false,
                'numbers' => [['role' => 'account', 'phone' => WhatsappScenario::ACCOUNT_PHONE, 'account_name' => 'Siti Aminah']],
            ],
        ],
        'not_found_count' => 0,
    ]);
});

it('D-853: pasien tanpa nomor sama sekali mendapat numbers kosong', function () {
    $this->ani->patient->update(['phone' => null]);

    ($this->preview)([$this->ani->id])->assertOk()->assertJsonPath('recipients.0.numbers', [])->assertJsonPath('recipients.0.needs_recipient_choice', false);
});

it('D-853: id cabang lain dan id yang tidak ada hilang dari daftar dan hanya menaikkan not_found_count', function () {
    $foreign = TriggerData::foreignAni();

    $response = ($this->preview)([$this->ani->id, $foreign->id, $foreign->id + 1000])->assertOk();

    expect($response->json('recipients'))->toHaveCount(1)->and($response->json('recipients.0.appointment_id'))->toBe($this->ani->id)
        ->and($response->json('not_found_count'))->toBe(2);
    $response->assertDontSee('Pasien Asing', false)->assertJsonMissing(['appointment_id' => $foreign->id]);
});

it('D-853: Superadmin melihat pendaftaran semua cabang', function () {
    $foreign = TriggerData::foreignAni();
    $superadmin = TriggerData::consent(User::factory()->create());
    $superadmin->assignRole('superadmin');

    ($this->preview)([$this->ani->id, $foreign->id], 'approve', $superadmin)->assertOk()->assertJsonPath('not_found_count', 0)->assertJsonCount(2, 'recipients');
});

it('D-853: pengguna tanpa izin appointments.manage mendapat 403 (aksi selain no_show); no_show memakai queue.manage', function (string $action, string $permission, int $status) {
    $user = TriggerData::consent(User::factory()->create());
    $user->givePermissionTo($permission);

    ($this->preview)([$this->ani->id], $action, $user)->assertStatus($status);
})->with([
    'setujui hanya dengan queue.manage' => ['approve', 'queue.manage', 403],
    'tolak hanya dengan queue.manage' => ['reject', 'queue.manage', 403],
    'batal hanya dengan queue.manage' => ['cancel', 'queue.manage', 403],
    'pindah jadwal hanya dengan queue.manage' => ['reschedule', 'queue.manage', 403],
    'tidak hadir hanya dengan appointments.manage' => ['no_show', 'appointments.manage', 403],
    'tidak hadir dengan queue.manage lolos otorisasi' => ['no_show', 'queue.manage', 200],
    'setujui dengan appointments.manage lolos otorisasi' => ['approve', 'appointments.manage', 200],
]);

it('D-853: pasien (peran patient) ditolak 403', function () {
    $patient = TriggerData::consent(User::factory()->create());
    $patient->assignRole('patient');

    ($this->preview)([$this->ani->id], 'approve', $patient)->assertForbidden();
});

it('D-853: ids dan action divalidasi (kosong, bukan integer, ganda, tidak dikenal, di atas 50)', function (array $payload, string $key) {
    $this->actingAs($this->scenario->assistant)->postJson(route('staff.appointments.whatsapp-recipients'), $payload)->assertUnprocessable()->assertJsonValidationErrors($key);
})->with([
    'tanpa ids' => [['action' => 'approve'], 'ids'],
    'ids kosong' => [['ids' => [], 'action' => 'approve'], 'ids'],
    'ids bukan integer' => [['ids' => ['abc'], 'action' => 'approve'], 'ids.0'],
    'ids ganda' => [['ids' => [1, 1], 'action' => 'approve'], 'ids.0'],
    'di atas batas' => [['ids' => range(1, ListPagination::MAX_PER_PAGE + 1), 'action' => 'approve'], 'ids'],
    'tanpa action' => [['ids' => [1]], 'action'],
    'action tidak dikenal' => [['ids' => [1], 'action' => 'hapus'], 'action'],
]);

it('D-853: tepat 50 id diterima', function () {
    ($this->preview)(range($this->ani->id + 1000, $this->ani->id + 999 + ListPagination::MAX_PER_PAGE))->assertOk()
        ->assertJsonPath('not_found_count', ListPagination::MAX_PER_PAGE);
});

it('D-853, 04-security-privacy: tanpa NIK, alamat, nomor referensi, atau keluhan di respons', function () {
    $this->budi->patient->update(['nik' => '1371010101010001', 'address' => 'Jl. Rahasia No. 7 Padang']);
    $this->budi->update(['reference_number' => 'BK-20361110-0042']);

    $body = ($this->preview)([$this->budi->id])->assertOk()->getContent();

    expect($body)->not->toContain('1371010101010001')->not->toContain('Jl. Rahasia')->not->toContain('BK-20361110-0042')
        ->not->toContain('nik')->not->toContain('address')->not->toContain('reference_number')->not->toContain('complaint');
});

it('tanpa N+1: jumlah query pratinjau sama untuk 2 pasien dan 50 pasien (profil akun dan tanpa akun)', function () {
    $count = function (array $ids): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->preview)($ids)->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    $baseline = [$this->budi->id, $this->ani->id];
    $count($baseline); // pemanasan cache izin
    $many = collect(range(1, ListPagination::MAX_PER_PAGE))->map(function (int $i): int {
        $patient = Patient::factory()->create([
            'account_user_id' => $i % 2 === 0 ? $this->scenario->account->id : null, 'name' => "Pasien $i", 'phone' => '6281500000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            'relationship_to_account' => $i % 2 === 0 ? FamilyRelationship::Child : null,
        ]);

        return Appointment::factory()->registered()->create([
            'patient_id' => $patient->id, 'appointment_session_id' => $this->scenario->session->id, 'created_by_user_id' => $this->scenario->assistant->id,
            'queue_number' => $i + 100, 'sort_order' => $i + 100,
        ])->id;
    })->all();

    expect($count($many))->toBe($count($baseline));
});

it('D-853: pembatas whatsapp-recipient-preview 60 per menit per pengguna; permintaan ke-61 mendapat 429', function () {
    for ($i = 0; $i < config('clinic.whatsapp_recipient_previews_per_minute'); $i++) {
        ($this->preview)([$this->ani->id])->assertOk();
    }

    ($this->preview)([$this->ani->id])->assertTooManyRequests();
});

it('D-853: pembatas bersifat per pengguna, bukan bersama', function () {
    for ($i = 0; $i < config('clinic.whatsapp_recipient_previews_per_minute'); $i++) {
        ($this->preview)([$this->ani->id])->assertOk();
    }
    $second = TriggerData::consent(User::factory()->create());
    $second->assignRole('superadmin');

    ($this->preview)([$this->ani->id], 'approve', $second)->assertOk();
});

it('D-853: status pendaftaran tidak membatasi pratinjau; hanya lingkup dan izin', function () {
    $done = TriggerData::ani($this->scenario, AppointmentStatus::NoShow);

    ($this->preview)([$done->id])->assertOk()->assertJsonPath('not_found_count', 0);
});
