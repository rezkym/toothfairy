<?php

use App\Enums\ChangeRequestStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;

dataset('endpoint klinis', [
    'lihat kunjungan', 'simpan catatan medis', 'simpan odontogram', 'ubah visibilitas', 'ajukan perubahan',
    'daftar permintaan perubahan', 'setujui perubahan', 'tolak perubahan', 'unggah lampiran',
]);

beforeEach(function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor()->sole()->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $owner->doctor()->sole()->id, 'branch_id' => $branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->record = MedicalRecord::factory()->create(['visit_id' => $this->visit->id, 'diagnosis' => 'Diagnosis privat', 'internal_note' => 'Catatan privat']);
    $this->changeRequest = MedicalChangeRequest::factory()->create(['medical_record_id' => $this->record->id, 'status' => ChangeRequestStatus::Pending]);
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $v = '/staff/visits/'.$this->visit->id;
    $this->endpoints = [
        'lihat kunjungan' => ['GET', $v, []],
        'simpan catatan medis' => ['PATCH', $v.'/medical-record', ['diagnosis' => 'Dicoba ubah']],
        'simpan odontogram' => ['PUT', $v.'/odontogram', ['entries' => []]],
        'ubah visibilitas' => ['PUT', $v.'/medical-record/visibility', ['field' => 'diagnosis', 'is_visible_to_patient' => true]],
        'ajukan perubahan' => ['POST', $v.'/medical-record/change-requests', ['proposed_values' => ['diagnosis' => 'Usulan'], 'reason' => 'Alasan']],
        'daftar permintaan perubahan' => ['GET', '/staff/change-requests', []],
        'setujui perubahan' => ['POST', '/staff/change-requests/'.$this->changeRequest->id.'/approve', []],
        'tolak perubahan' => ['POST', '/staff/change-requests/'.$this->changeRequest->id.'/reject', ['review_note' => 'Catatan']],
        'unggah lampiran' => ['POST', $v.'/files', ['files' => []]],
    ];
});

it('ACCESS-07, D-28, D-181: superadmin tidak bisa membaca atau mengubah catatan medis lewat endpoint klinis mana pun', function (string $endpoint) {
    [$method, $url, $body] = $this->endpoints[$endpoint];
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->superadmin)->json($method, $url, $body)->assertForbidden()->assertDontSee('Diagnosis privat')->assertDontSee('Catatan privat');
    expect($this->record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('media', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('endpoint klinis');

it('ACCESS-07, D-28, D-181: superadmin tetap ditolak walau permission klinis diberikan manual', function (string $endpoint) {
    $this->superadmin->givePermissionTo(['medical-records.view', 'medical-records.edit', 'medical-records.request-change', 'medical-files.manage']);
    [$method, $url, $body] = $this->endpoints[$endpoint];
    $this->actingAs($this->superadmin)->json($method, $url, $body)->assertForbidden()->assertDontSee('Diagnosis privat')->assertDontSee('Catatan privat');
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('media', 0);
})->with('endpoint klinis');

it('ACCESS-07, D-181: pengguna tanpa peran klinis dan tanpa izin ditolak di semua endpoint klinis', function (string $endpoint) {
    [$method, $url, $body] = $this->endpoints[$endpoint];
    $plain = User::factory()->withCurrentConsent()->create();
    $this->actingAs($plain)->json($method, $url, $body)->assertForbidden()->assertDontSee('Diagnosis privat');
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('media', 0);
})->with('endpoint klinis');
