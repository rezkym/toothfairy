<?php

use App\Enums\AssignmentStatus;
use App\Enums\ChangeRequestStatus;
use App\Enums\DelegationStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\MedicalRecordVisibility;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2036-11-10 03:00:00', 'UTC'));
    $this->actor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->actor->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->url = '/staff/visits/'.$this->visit->id;
    $this->open = fn (User $user) => $this->actingAs($user)->get($this->url);
    $this->contract = fn (Assert $page) => $page->component('staff/visits/show', false)
        ->has('visit')->has('medicalRecord')->has('fields')->has('can');
});

it('MED-02, D-167: dokter pemilik membuka halaman dengan header, catatan kosong dan version null bila belum disimpan', function () {
    ($this->open)(($this->actor))->assertOk()->assertInertia(fn (Assert $page) => ($this->contract)($page)
        ->where('visit', [
            'id' => $this->visit->id, 'patient_name' => $this->visit->patient->name,
            'medical_record_number' => $this->visit->patient->medical_record_number,
            'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'started_at' => '2036-11-10T03:00:00.000000Z',
        ])
        ->where('medicalRecord', [
            'complaint' => null, 'findings' => null, 'diagnosis' => null, 'treatment' => null, 'medication' => null,
            'summary' => null, 'recommendation' => null, 'internal_note' => null, 'treatment_choices' => [], 'version' => null,
        ])
        ->where('can', ['update_medical_record' => true, 'request_change' => false]));
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-02, D-167: field memuat isi, version dan hanya kunci whitelist tanpa kolom teknis', function () {
    MedicalRecord::factory()->create([
        'visit_id' => $this->visit->id, 'complaint' => 'Keluhan fiktif', 'findings' => 'Hasil fiktif', 'diagnosis' => 'Diagnosis fiktif',
        'treatment' => 'Tindakan fiktif', 'medication' => 'Resep fiktif', 'summary' => 'Ringkasan fiktif',
        'recommendation' => 'Rekomendasi fiktif', 'internal_note' => 'Catatan privat fiktif', 'version' => 3,
        'updated_by_user_id' => $this->actor->id,
    ]);
    $props = ($this->open)(($this->actor))->assertOk()->assertInertia(fn (Assert $page) => ($this->contract)($page))->inertiaProps();
    expect(array_keys($props['visit']))->toBe(['id', 'patient_name', 'medical_record_number', 'doctor_name', 'branch_name', 'branch_timezone', 'started_at'])
        ->and(array_keys($props['medicalRecord']))->toBe(['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note', 'treatment_choices', 'version'])
        ->and($props['medicalRecord']['diagnosis'])->toBe('Diagnosis fiktif')
        ->and($props['medicalRecord']['internal_note'])->toBe('Catatan privat fiktif')
        ->and($props['medicalRecord']['version'])->toBe(3)
        ->and(array_keys($props['can']))->toBe(['update_medical_record', 'request_change']);
});

it('MED-09, DL-26, D-167: label visibilitas default, override tabel, internal_note selalu tersembunyi, odontogram tidak ikut', function () {
    $record = MedicalRecord::factory()->create(['visit_id' => $this->visit->id]);
    $labels = [
        'complaint' => 'Keluhan', 'findings' => 'Hasil pemeriksaan', 'diagnosis' => 'Diagnosis', 'treatment' => 'Tindakan',
        'medication' => 'Obat/resep', 'summary' => 'Ringkasan pemeriksaan', 'recommendation' => 'Rekomendasi perawatan', 'internal_note' => 'Catatan internal',
    ];
    $expected = fn (array $visible) => array_map(
        fn (string $key) => ['key' => $key, 'label' => $labels[$key], 'is_visible_to_patient' => in_array($key, $visible, true)],
        array_keys($labels),
    );
    ($this->open)(($this->actor))->assertInertia(fn (Assert $page) => ($this->contract)($page)->where('fields', $expected(['summary', 'recommendation'])));
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'diagnosis', 'is_visible_to_patient' => true]);
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'summary', 'is_visible_to_patient' => false]);
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'internal_note', 'is_visible_to_patient' => true]);
    ($this->open)(($this->actor))->assertInertia(fn (Assert $page) => ($this->contract)($page)->where('fields', $expected(['diagnosis', 'recommendation'])));
});

it('MED-02, D-167: visibilitas record kunjungan lain tidak bocor', function () {
    $other = MedicalRecord::factory()->create();
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $other->id, 'field_key' => 'diagnosis', 'is_visible_to_patient' => true]);
    MedicalRecord::factory()->create(['visit_id' => $this->visit->id]);
    $props = ($this->open)(($this->actor))->assertOk()->assertInertia(fn (Assert $page) => ($this->contract)($page))->inertiaProps();
    expect(collect($props['fields'])->firstWhere('key', 'diagnosis')['is_visible_to_patient'])->toBeFalse();
});

it('MED-02, D-165/D-167: dokter pemilik tetap 200 untuk kunjungan selesai, praktik dan dokter nonaktif', function () {
    $this->visit->update(['finished_at' => now()]);
    DoctorBranch::query()->where('doctor_id', $this->doctor->id)->update(['is_active' => false]);
    $this->branch->update(['is_active' => false]);
    $this->doctor->update(['is_active' => false]);
    ($this->open)(($this->actor))->assertOk()->assertInertia(fn (Assert $page) => ($this->contract)($page));
});

it('D-167, D-191 (d)1, domains/06-clinical-records/backend.md §4.1: dokter yang tidak pernah menangani pasien itu 404 tanpa isi klinis dan tanpa log', function () {
    MedicalRecord::factory()->create(['visit_id' => $this->visit->id, 'diagnosis' => 'Diagnosis privat']);
    $other = User::factory()->doctor()->withCurrentConsent()->create();
    ($this->open)(($other))->assertNotFound()->assertDontSee('Diagnosis privat');
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-191 (b)(d)1, ACCESS-12: dokter yang pernah menangani pasien itu 200 hanya-baca, catatan internal null, tercatat satu baris log', function () {
    MedicalRecord::factory()->create(['visit_id' => $this->visit->id, 'diagnosis' => 'Diagnosis privat', 'internal_note' => 'Catatan privat fiktif']);
    $other = User::factory()->doctor()->withCurrentConsent()->create();
    $otherDoctor = $other->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $this->branch->id]);
    Visit::factory()->create([
        'patient_id' => $this->visit->patient_id, 'doctor_id' => $otherDoctor->id, 'branch_id' => $this->branch->id, 'started_at' => now()->subYear(),
    ]);

    $props = ($this->open)(($other))->assertOk()->assertDontSee('Catatan privat fiktif')
        ->assertInertia(fn (Assert $page) => ($this->contract)($page))->inertiaProps();
    expect($props['medicalRecord']['diagnosis'])->toBe('Diagnosis privat')
        ->and($props['medicalRecord']['internal_note'])->toBeNull()
        ->and($props['can'])->toBe(['update_medical_record' => false, 'request_change' => false]);
    $this->assertDatabaseCount('activity_log', 1);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'medical-records', 'description' => 'view_cross_doctor_history', 'causer_id' => $other->id, 'subject_id' => $this->visit->id]);
});

it('MED-02, D-167: asisten dalam scope 200 dengan internal_note dan tanpa hak simpan, selain itu 404', function () {
    MedicalRecord::factory()->create(['visit_id' => $this->visit->id, 'internal_note' => 'Catatan privat fiktif', 'diagnosis' => 'Diagnosis privat']);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $props = ($this->open)(($assistant))->assertOk()->assertInertia(fn (Assert $page) => ($this->contract)($page))->inertiaProps();
    expect($props['medicalRecord']['internal_note'])->toBe('Catatan privat fiktif')
        ->and($props['can'])->toBe(['update_medical_record' => false, 'request_change' => true]);

    // Penugasan lain yang aktif agar gerbang onboarding global (D-167) tidak mengalihkan sebelum Policy.
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    $assignment = DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->where('doctor_id', $this->doctor->id)->sole();
    $assignment->update(['status' => AssignmentStatus::Revoked]);
    ($this->open)(($assistant))->assertNotFound()->assertDontSee('Diagnosis privat');
    $assignment->update(['status' => AssignmentStatus::Active]);

    DoctorBranch::query()->where('doctor_id', $this->doctor->id)->update(['is_active' => false]);
    ($this->open)(($assistant))->assertNotFound();
    DoctorBranch::query()->where('doctor_id', $this->doctor->id)->update(['is_active' => true]);
    $this->branch->update(['is_active' => false]);
    ($this->open)(($assistant))->assertNotFound();
    $this->branch->update(['is_active' => true]);

    $outside = User::factory()->assistantOf($this->doctor, Branch::factory()->create())->withCurrentConsent()->create();
    ($this->open)(($outside))->assertNotFound()->assertDontSee('Diagnosis privat');
    // D-511, D-582: dokter nonaktif menutup praktiknya, jadi detail kunjungan tertutup bagi asisten; aktif lagi membukanya.
    $this->doctor->update(['is_active' => false]);
    ($this->open)(($assistant))->assertNotFound()->assertDontSee('Diagnosis privat');
    $this->doctor->update(['is_active' => true]);
    ($this->open)(($assistant))->assertOk();
});

it('D-167: superadmin berizin membaca; superadmin tanpa permission, role lain, tanpa permission, pasien dan tamu ditolak', function () {
    MedicalRecord::factory()->create(['visit_id' => $this->visit->id, 'diagnosis' => 'Diagnosis privat']);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    ($this->open)(($superadmin))->assertOk()->assertSee('Diagnosis privat');
    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');
    ($this->open)(($superadmin->fresh()))->assertForbidden()->assertDontSee('Diagnosis privat');

    $plain = User::factory()->withCurrentConsent()->create();
    ($this->open)(($plain))->assertForbidden();
    $plain->givePermissionTo('medical-records.view');
    ($this->open)(($plain))->assertForbidden();

    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    ($this->open)(($patient))->assertForbidden()->assertDontSee('Diagnosis privat');

    $this->actingAs($this->actor);
    Role::findByName('doctor')->revokePermissionTo('medical-records.view');
    app()->make(PermissionRegistrar::class)->forgetCachedPermissions();
    ($this->open)(($this->actor))->assertForbidden();
});

it('D-167: tamu diarahkan ke login dan ID hilang 404', function () {
    $this->get($this->url)->assertRedirect('/login');
    $this->actingAs($this->actor)->get('/staff/visits/'.($this->visit->id + 1000))->assertNotFound();
});

it('D-167: GET read-only tidak membuat record, visibilitas, log atau mengubah kunjungan', function () {
    $before = $this->visit->refresh()->getRawOriginal();
    ($this->open)(($this->actor))->assertOk();
    expect($this->visit->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-06, ACCESS-10, D-169: can.update_medical_record true untuk asisten berdelegasi efektif dan false bila tidak berlaku', function (string $case, bool $expected) {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $attributes = ['doctor_id' => $this->doctor->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $this->branch->id, 'valid_until' => now()->addDay()];
    match ($case) {
        'berlaku' => MedicalEditDelegation::factory()->create($attributes),
        'kedaluwarsa' => MedicalEditDelegation::factory()->create([...$attributes, 'valid_until' => now()->subSecond()]),
        'dicabut' => MedicalEditDelegation::factory()->create([...$attributes, 'status' => DelegationStatus::Revoked, 'revoked_at' => now()]),
        'izin tampilan saja' => MedicalEditDelegation::factory()->create([...$attributes, 'allowed_fields' => [], 'can_manage_visibility' => true]),
        'odontogram saja' => MedicalEditDelegation::factory()->create([...$attributes, 'allowed_fields' => ['odontogram']]),
        'dokter lain' => MedicalEditDelegation::factory()->create([...$attributes, 'doctor_id' => User::factory()->doctor()->create()->doctor()->sole()->id]),
        'tanpa delegasi' => null,
    };
    ($this->open)(($assistant))->assertOk()->assertInertia(fn (Assert $page) => ($this->contract)($page)
        ->where('can', ['update_medical_record' => $expected, 'request_change' => false]));
})->with([
    'berlaku' => ['berlaku', true], 'kedaluwarsa' => ['kedaluwarsa', false], 'dicabut' => ['dicabut', false],
    'izin tampilan saja' => ['izin tampilan saja', false], 'odontogram saja' => ['odontogram saja', false],
    'dokter lain' => ['dokter lain', false], 'tanpa delegasi' => ['tanpa delegasi', false],
]);

it('MED-04, D-176: pengajuan butuh record dan hak create, konflik hanya permintaan terakhir asisten sendiri di kunjungan ini', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    ($this->open)($assistant)->assertInertia(fn (Assert $page) => $page->where('can.request_change', false)->where('latestChangeRequest', null));
    $record = MedicalRecord::factory()->create(['visit_id' => $this->visit->id]);
    $conflict = MedicalChangeRequest::factory()->create([
        'medical_record_id' => $record->id, 'requested_by_user_id' => $assistant->id, 'status' => ChangeRequestStatus::Conflict,
    ]);
    MedicalChangeRequest::factory()->create(['medical_record_id' => $record->id]);
    MedicalChangeRequest::factory()->create(['requested_by_user_id' => $assistant->id]);
    ($this->open)($assistant)->assertInertia(fn (Assert $page) => $page->where('can.request_change', true)->where('latestChangeRequest', [
        'id' => $conflict->id, 'status' => 'conflict', 'status_label' => 'Konflik',
    ]));
    $pending = MedicalChangeRequest::factory()->create(['medical_record_id' => $record->id, 'requested_by_user_id' => $assistant->id]);
    ($this->open)($assistant)->assertInertia(fn (Assert $page) => $page->where('latestChangeRequest', [
        'id' => $pending->id, 'status' => 'pending', 'status_label' => 'Menunggu',
    ]));
    ($this->open)($this->actor)->assertInertia(fn (Assert $page) => $page->where('can.request_change', false)->where('latestChangeRequest', null));
    MedicalEditDelegation::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $assistant->id]);
    ($this->open)($assistant)->assertInertia(fn (Assert $page) => $page->where('can.update_medical_record', true)->where('can.request_change', true));
    Role::findByName('assistant')->revokePermissionTo('medical-records.request-change');
    ($this->open)($assistant)->assertInertia(fn (Assert $page) => $page->where('can.request_change', false));
});

/**
 * Bank tindakan uji (D-1029): tiga aktif yang berlaku di Cabang Utama (urutan tampil bukan urutan id), satu nonaktif, dan satu
 * milik cabang lain. Catatan kunjungan memilih "Tambal gigi" lalu tindakan nonaktif itu, dan pernah melepas "Scaling".
 *
 * @return array<string, Treatment>
 */
function staffVisitTreatments(Visit $visit): array
{
    $bank = [
        'scaling' => Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => 2]),
        'filling' => Treatment::factory()->create(['name' => 'Tambal gigi', 'sort_order' => 1]),
        'local' => Treatment::factory()->forBranch($visit->branch)->create(['name' => 'Paket scaling anak', 'sort_order' => 2]),
        'inactive' => Treatment::factory()->inactive()->create(['name' => 'Aplikasi fluor', 'sort_order' => 0]),
        'foreign' => Treatment::factory()->forBranch(Branch::factory()->create(['name' => 'Cabang Barat']))->create(['name' => 'Paket Barat', 'sort_order' => 0]),
    ];
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $bank['scaling']->id, 'treatment_name' => 'Scaling', 'superseded_at' => now()]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $bank['filling']->id, 'treatment_name' => 'Tambal gigi']);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $bank['inactive']->id, 'treatment_name' => 'Aplikasi fluor']);
    $bank['filling']->update(['name' => 'Tambal gigi komposit']);

    return $bank;
}

it('D-1026, D-1029: pilihan berlaku dikirim dengan salinan nama urut dipilih, dan daftar pilihan hanya tindakan aktif yang berlaku di cabang kunjungan', function () {
    $bank = staffVisitTreatments($this->visit);

    $props = ($this->open)($this->actor)->assertOk()->assertDontSee('Paket Barat')->inertiaProps();

    expect($props['medicalRecord']['treatment_choices'])->toBe([
        ['id' => $bank['filling']->id, 'name' => 'Tambal gigi'], ['id' => $bank['inactive']->id, 'name' => 'Aplikasi fluor'],
    ])->and($props['treatmentOptions'])->toBe([
        ['id' => $bank['filling']->id, 'name' => 'Tambal gigi komposit'],
        ['id' => $bank['scaling']->id, 'name' => 'Scaling'],
        ['id' => $bank['local']->id, 'name' => 'Paket scaling anak'],
    ]);
});

it('D-1029: daftar pilihan terisi untuk asisten yang boleh menyimpan langsung atau mengajukan perubahan', function (bool $delegated) {
    staffVisitTreatments($this->visit);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    if ($delegated) {
        MedicalEditDelegation::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $assistant->id]);
    }

    $props = ($this->open)($assistant)->assertOk()->inertiaProps();

    expect($props['can'])->toBe(['update_medical_record' => $delegated, 'request_change' => true])
        ->and(array_column($props['treatmentOptions'], 'name'))->toBe(['Tambal gigi komposit', 'Scaling', 'Paket scaling anak']);
})->with(['mengajukan saja' => false, 'berdelegasi' => true]);

it('D-1029: akun yang hanya membaca mendapat pilihan berlaku tanpa daftar pilihan dan tanpa query bank tindakan', function (string $role) {
    $bank = staffVisitTreatments($this->visit);
    if ($role === 'superadmin') {
        $viewer = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    } else {
        $viewer = User::factory()->doctor()->withCurrentConsent()->create();
        $otherDoctor = $viewer->doctor()->sole();
        DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $this->branch->id]);
        Visit::factory()->create(['patient_id' => $this->visit->patient_id, 'doctor_id' => $otherDoctor->id, 'branch_id' => $this->branch->id, 'started_at' => now()->subYear()]);
    }

    DB::enableQueryLog();
    try {
        $props = ($this->open)($viewer)->assertOk()->inertiaProps();
        $bankQueries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_contains($query, 'from `treatments`'))->all();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($props['treatmentOptions'])->toBe([])->and($bankQueries)->toBe([])
        ->and($props['medicalRecord']['treatment_choices'])->toBe([
            ['id' => $bank['filling']->id, 'name' => 'Tambal gigi'], ['id' => $bank['inactive']->id, 'name' => 'Aplikasi fluor'],
        ]);
})->with(['superadmin', 'dokter lain']);
