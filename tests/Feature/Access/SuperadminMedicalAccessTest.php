<?php

use App\Enums\ChangeRequestStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

const CLINICAL_READ_ENDPOINTS = ['lihat kunjungan', 'daftar permintaan perubahan', 'cetak PDF ringkasan kunjungan'];

const CLINICAL_WRITE_ENDPOINTS = [
    'simpan catatan medis', 'simpan odontogram', 'simpan gigi periodontal', 'ubah jenis gigi', 'ubah visibilitas', 'ajukan perubahan',
    'setujui perubahan', 'tolak perubahan', 'unggah lampiran', 'buat tindak lanjut', 'ubah tindak lanjut',
];

dataset('endpoint klinis', [...CLINICAL_READ_ENDPOINTS, ...CLINICAL_WRITE_ENDPOINTS]);

dataset('endpoint baca klinis', CLINICAL_READ_ENDPOINTS);

dataset('endpoint tulis klinis', CLINICAL_WRITE_ENDPOINTS);

beforeEach(function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor()->sole()->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $owner->doctor()->sole()->id, 'branch_id' => $branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->record = MedicalRecord::factory()->create(['visit_id' => $this->visit->id, 'diagnosis' => 'Diagnosis privat', 'internal_note' => 'Catatan privat']);
    $this->changeRequest = MedicalChangeRequest::factory()->create(['medical_record_id' => $this->record->id, 'status' => ChangeRequestStatus::Pending]);
    $this->followUp = FollowUp::factory()->create(['visit_id' => $this->visit->id, 'note' => 'Saran privat']);
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $v = '/staff/visits/'.$this->visit->id;
    $this->endpoints = [
        'lihat kunjungan' => ['GET', $v, []],
        'simpan catatan medis' => ['PATCH', $v.'/medical-record', ['diagnosis' => 'Dicoba ubah']],
        'simpan odontogram' => ['PUT', $v.'/odontogram', ['entries' => []]],
        'simpan gigi periodontal' => ['PUT', $v.'/periodontal/16', ['sites' => [['site' => 'mid_buccal', 'probing_depth_mm' => 4]], 'base_version' => 0]],
        'ubah jenis gigi' => ['PUT', $v.'/dentition', ['dentition' => 'mixed']],
        'ubah visibilitas' => ['PUT', $v.'/medical-record/visibility', ['field' => 'diagnosis', 'is_visible_to_patient' => true]],
        'ajukan perubahan' => ['POST', $v.'/medical-record/change-requests', ['proposed_values' => ['diagnosis' => 'Usulan'], 'reason' => 'Alasan']],
        'daftar permintaan perubahan' => ['GET', '/staff/change-requests', []],
        'setujui perubahan' => ['POST', '/staff/change-requests/'.$this->changeRequest->id.'/approve', []],
        'tolak perubahan' => ['POST', '/staff/change-requests/'.$this->changeRequest->id.'/reject', ['review_note' => 'Catatan']],
        'unggah lampiran' => ['POST', $v.'/files', ['files' => []]],
        'buat tindak lanjut' => ['POST', $v.'/follow-ups', ['note' => 'Dicoba']],
        'ubah tindak lanjut' => ['PATCH', '/staff/follow-ups/'.$this->followUp->id, ['note' => 'Dicoba ubah']],
        'cetak PDF ringkasan kunjungan' => ['GET', $v.'/summary.pdf', []],
    ];
});

it('ACCESS-07, D-28, D-181: superadmin tidak bisa mengubah catatan medis lewat endpoint tulis klinis mana pun', function (string $endpoint) {
    [$method, $url, $body] = $this->endpoints[$endpoint];
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->superadmin)->json($method, $url, $body)->assertForbidden()->assertDontSee('Diagnosis privat')->assertDontSee('Catatan privat')->assertDontSee('Saran privat');
    expect($this->record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('follow_ups', 1);
    expect($this->followUp->refresh()->note)->toBe('Saran privat');
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('periodontal_measurements', 0);
    expect($this->visit->patient->refresh()->dentitionPreference)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('media', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('endpoint tulis klinis');

it('ACCESS-07, D-28, D-181: superadmin tetap ditolak menulis walau permission klinis diberikan manual', function (string $endpoint) {
    $this->superadmin->givePermissionTo(['medical-records.view', 'medical-records.edit', 'medical-records.request-change', 'medical-files.manage']);
    [$method, $url, $body] = $this->endpoints[$endpoint];
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->superadmin)->json($method, $url, $body)->assertForbidden()->assertDontSee('Diagnosis privat')->assertDontSee('Catatan privat');
    expect($this->record->refresh()->getRawOriginal())->toBe($before)->and($this->followUp->refresh()->note)->toBe('Saran privat')
        ->and($this->changeRequest->refresh()->status)->toBe(ChangeRequestStatus::Pending)
        ->and($this->visit->patient->refresh()->dentitionPreference)->toBeNull();
    $this->assertDatabaseCount('follow_ups', 1);
    $this->assertDatabaseCount('periodontal_measurements', 0);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('media', 0);
})->with('endpoint tulis klinis');

it('ACCESS-07, D-181: superadmin membaca endpoint baca klinis, juga bila permission klinis diberikan manual, dengan satu catatan per pembukaan', function (string $endpoint, bool $manualPermission) {
    if ($manualPermission) {
        $this->superadmin->givePermissionTo(['medical-records.view', 'medical-records.edit', 'medical-records.request-change', 'medical-files.manage']);
    }
    [$method, $url, $body] = $this->endpoints[$endpoint];
    $this->actingAs($this->superadmin)->call($method, $url, $body)->assertOk();
    $this->assertDatabaseCount('activity_log', 1);
})->with('endpoint baca klinis')->with([false, true]);

it('ACCESS-07, D-181: pengguna tanpa peran klinis dan tanpa izin ditolak di semua endpoint klinis', function (string $endpoint) {
    [$method, $url, $body] = $this->endpoints[$endpoint];
    $plain = User::factory()->withCurrentConsent()->create();
    $this->actingAs($plain)->json($method, $url, $body)->assertForbidden()->assertDontSee('Diagnosis privat');
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('media', 0);
})->with('endpoint klinis');

dataset('endpoint lampiran klinis', ['unduh lampiran', 'ubah visibilitas lampiran']);

function privateMedicalFile(Visit $visit): Media
{
    return $visit->addMediaFromString("%PDF-1.4\n%%EOF\n% isi privat")->usingName('Lampiran privat')->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => 1, 'visible_to_patient' => false])->toMediaCollection('medical_files');
}

// Lampiran dibuat di dalam test ini (bukan beforeEach) agar assertion `media` = 0 pada test endpoint klinis lain tetap berlaku.
it('ACCESS-07, D-28, D-185: superadmin tidak bisa mengatur visibilitas lampiran medis, juga dengan permission manual', function (bool $manualPermission) {
    Storage::fake('medical');
    $media = privateMedicalFile($this->visit);
    if ($manualPermission) {
        $this->superadmin->givePermissionTo(['medical-records.view', 'medical-files.manage']);
    }

    $this->actingAs($this->superadmin)->json('PUT', '/staff/files/'.$media->id.'/visibility', ['is_visible_to_patient' => true])
        ->assertForbidden()->assertDontSee('isi privat')->assertDontSee('Lampiran privat');
    expect($media->refresh()->getCustomProperty('visible_to_patient'))->toBeFalse();
    $this->assertDatabaseCount('media', 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with([false, true]);

it('ACCESS-07, D-185: superadmin mengunduh lampiran medis, juga dengan permission manual, dengan satu catatan unduhan', function (bool $manualPermission) {
    Storage::fake('medical');
    $media = privateMedicalFile($this->visit);
    if ($manualPermission) {
        $this->superadmin->givePermissionTo(['medical-records.view', 'medical-files.manage']);
    }

    $this->actingAs($this->superadmin)->get('/files/'.$media->id.'/download')->assertOk();
    expect($media->refresh()->getCustomProperty('visible_to_patient'))->toBeFalse();
    $this->assertDatabaseCount('media', 1);
    $this->assertDatabaseHas('activity_log', ['description' => 'download_medical_file', 'causer_id' => $this->superadmin->id]);
    $this->assertDatabaseCount('activity_log', 1);
})->with([false, true]);

it('ACCESS-07, D-185: pengguna tanpa peran klinis dan tanpa izin ditolak di endpoint lampiran', function (string $endpoint) {
    Storage::fake('medical');
    $media = $this->visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => 1, 'visible_to_patient' => true])->toMediaCollection('medical_files');
    [$method, $url, $body] = $endpoint === 'unduh lampiran'
        ? ['GET', '/files/'.$media->id.'/download', []]
        : ['PUT', '/staff/files/'.$media->id.'/visibility', ['is_visible_to_patient' => false]];

    $this->actingAs(User::factory()->withCurrentConsent()->create())->json($method, $url, $body)->assertForbidden();
    expect($media->refresh()->getCustomProperty('visible_to_patient'))->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
})->with('endpoint lampiran klinis');

it('ACCESS-07, ACCESS-12, D-191 (b): superadmin membaca kunjungan petugas dengan view_medical_records, bukan log lintas dokter; portal pasien tetap 403', function (bool $withDoctorProfile) {
    $other = User::factory()->doctor()->withCurrentConsent()->create();
    Visit::factory()->create([
        'patient_id' => $this->visit->patient_id, 'doctor_id' => $other->doctor()->sole()->id, 'branch_id' => $this->visit->branch_id,
    ]);
    $this->superadmin->givePermissionTo(['medical-records.view', 'appointments.book-own']);
    if ($withDoctorProfile) {
        Doctor::factory()->for($this->superadmin)->create();
    }
    $this->actingAs($this->superadmin)->get('/staff/visits/'.$this->visit->id)->assertOk();
    $this->get('/visits')->assertForbidden();
    $this->get('/visits/'.$this->visit->id)->assertForbidden()->assertDontSee('Diagnosis privat');
    $this->assertDatabaseCount('activity_log', 1);
    $this->assertDatabaseHas('activity_log', ['description' => 'view_medical_records', 'causer_id' => $this->superadmin->id]);
})->with([false, true]);
