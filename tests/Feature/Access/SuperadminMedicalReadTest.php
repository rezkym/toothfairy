<?php

use App\Enums\ChangeRequestStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\PeriodontalMeasurement;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;

/*
| Superadmin membaca semua data medis semua cabang tanpa hak ubah, dan setiap pembukaan dicatat (domains/06-clinical-records/spec.md
| §2 dan §4.14). Fixture tetap: pasien Budi Santoso, kunjungan drg. Rina di Cabang Timur, kunjungan drg. Sari di Cabang Barat.
*/

const SUPERADMIN_READ_SECRETS = [
    'Keluhan privat', 'Diagnosis privat', 'Catatan internal privat', 'Lampiran privat', 'Saran privat', 'Budi Santoso',
];

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('medical');
    $this->travelTo(CarbonImmutable::parse('2036-11-10 03:00:00', 'UTC'));

    $this->east = Branch::factory()->create(['name' => 'Cabang Timur', 'timezone' => 'Asia/Jakarta']);
    $this->west = Branch::factory()->create(['name' => 'Cabang Barat', 'timezone' => 'Asia/Jakarta']);
    $this->rina = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $this->rina->doctor()->sole()->update(['display_name' => 'drg. Rina']);
    $this->sari = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Sari Dewi']);
    $this->sari->doctor()->sole()->update(['display_name' => 'drg. Sari']);
    $this->patient = Patient::factory()->create(['name' => 'Budi Santoso']);

    $this->visitBy = function (User $doctorUser, Branch $branch, string $startsAt, ?Patient $patient = null): Visit {
        $doctor = $doctorUser->doctor()->sole();
        DoctorBranch::query()->firstOrCreate(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        $start = CarbonImmutable::parse($startsAt, 'UTC');
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => $start, 'ends_at' => $start->addHour(),
        ]);
        $appointment = Appointment::factory()->registered()->for($session, 'session')
            ->create(['patient_id' => ($patient ?? $this->patient)->id]);

        return Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $start]);
    };

    $this->older = ($this->visitBy)($this->sari, $this->west, '2036-10-01 02:00:00');
    $this->visit = ($this->visitBy)($this->rina, $this->east, '2036-11-03 02:00:00');
    $this->record = MedicalRecord::factory()->create([
        'visit_id' => $this->visit->id, 'complaint' => 'Keluhan privat', 'diagnosis' => 'Diagnosis privat',
        'internal_note' => 'Catatan internal privat',
    ]);
    $this->caries = ToothCondition::factory()->create(['label' => 'Karies privat']);
    OdontogramEntry::factory()->create([
        'visit_id' => $this->older->id, 'patient_id' => $this->patient->id, 'tooth_number' => 11, 'surface' => null,
        'tooth_condition_id' => $this->caries->id, 'note' => 'Gigi dari cabang lain',
    ]);
    OdontogramEntry::factory()->create([
        'visit_id' => $this->visit->id, 'patient_id' => $this->patient->id, 'tooth_number' => 16, 'surface' => null,
        'tooth_condition_id' => $this->caries->id, 'note' => 'Gigi hari ini',
    ]);
    PeriodontalMeasurement::factory()->create([
        'visit_id' => $this->visit->id, 'patient_id' => $this->patient->id, 'tooth_number' => 16, 'site' => 'mid_buccal',
        'probing_depth_mm' => 5, 'recession_mm' => 1, 'recorded_by_user_id' => $this->rina->id,
    ]);
    $this->followUp = FollowUp::factory()->create(['visit_id' => $this->visit->id, 'note' => 'Saran privat']);
    $this->changeRequest = MedicalChangeRequest::factory()->create([
        'medical_record_id' => $this->record->id, 'status' => ChangeRequestStatus::Pending,
    ]);

    $this->attach = fn (Visit $visit, string $name = 'Lampiran privat'): Media => $visit
        ->addMediaFromString("%PDF-1.4\n%%EOF\n% isi privat")->usingName($name)->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $this->rina->id, 'visible_to_patient' => false])
        ->toMediaCollection(Visit::MEDICAL_FILES_COLLECTION);
    $this->media = ($this->attach)($this->visit);

    $this->superadmin = User::factory()->withCurrentConsent()->create(['name' => 'Pemilik Klinik'])->assignRole('superadmin');
    $this->version = app(HandleInertiaRequests::class)->version(Request::create('/'));
    $this->visitUrl = '/staff/visits/'.$this->visit->id;
    $this->patientUrl = '/staff/patients/'.$this->patient->id;
    $this->calendarAppointmentId = $this->visit->appointment_id;
    $this->logs = fn () => Activity::query()->orderBy('id')->get();
    $this->medicalReads = fn (): array => Activity::query()->where('description', 'view_medical_records')->orderBy('id')->get()
        ->map(fn (Activity $log): array => [
            'log_name' => $log->log_name, 'causer_id' => $log->causer_id, 'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id, 'properties' => collect($log->properties->toArray())->sortKeys()->all(),
        ])->all();
    $this->read = fn (?Visit $subjectVisit, ?Patient $subjectPatient, string $source, ?int $patientId, array $visitIds, ?User $reader = null): array => [
        'log_name' => 'medical-records',
        'causer_id' => ($reader ?? $this->superadmin)->id,
        'subject_type' => $subjectVisit?->getMorphClass() ?? $subjectPatient?->getMorphClass(),
        'subject_id' => $subjectVisit->id ?? $subjectPatient?->id,
        'properties' => ['patient_id' => $patientId, 'source' => $source, 'visit_ids' => $visitIds],
    ];
});

// ---------------------------------------------------------------- halaman kunjungan

it('ACCESS-07, ACCESS-12: Superadmin membuka kunjungan cabang mana pun dengan isi lengkap termasuk catatan internal, tanpa hak ubah apa pun', function () {
    $props = $this->actingAs($this->superadmin)->get($this->visitUrl)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/visits/show', false))->inertiaProps();

    expect($props['medicalRecord']['diagnosis'])->toBe('Diagnosis privat')
        ->and($props['medicalRecord']['internal_note'])->toBe('Catatan internal privat')
        ->and(array_column($props['odontogram']['entries'], 'tooth_number'))->toBe([16])
        ->and(array_column($props['odontogram_detail']['periodontal']['measurements'], 'tooth_number'))->toBe([16])
        ->and(array_column($props['files'], 'id'))->toBe([$this->media->id])
        ->and(array_column($props['follow_ups'], 'note'))->toBe(['Saran privat'])
        ->and($props['can_view_files'])->toBeTrue()
        ->and($props['can_manage_files'])->toBeFalse()
        ->and($props['can'])->toBe(['update_medical_record' => false, 'request_change' => false])
        ->and($props['odontogram']['can'])->toBe(['update' => false])
        ->and($props['odontogram_detail']['periodontal']['can'])->toBe(['update' => false])
        ->and($props['odontogram_detail']['periodontal'])->not->toHaveKey('versions')
        ->and($props['odontogram_dentition']['can'])->toBe(['update' => false])
        ->and($props['visibility']['can_update'])->toBeFalse()
        ->and($props['visibility']['request_permission_url'])->toBeNull()
        ->and($props['can_update_follow_ups'])->toBeFalse()
        ->and(array_column($props['follow_ups'], 'can_update'))->toBe([false]);
});

it('ACCESS-12: kondisi gigi terkini dari semua dokter dan cabang, kartu riwayat berisi kunjungan dokter lain dari dokter kunjungan ini', function () {
    $own = ($this->visitBy)($this->rina, $this->west, '2036-09-01 02:00:00');
    ($this->visitBy)($this->sari, $this->west, '2036-09-02 02:00:00', Patient::factory()->create());

    $props = $this->actingAs($this->superadmin)->get($this->visitUrl)->assertOk()->inertiaProps();

    expect(array_column($props['odontogram']['latest'], 'note', 'tooth_number'))->toBe([11 => 'Gigi dari cabang lain'])
        ->and(array_column($props['history'], 'id'))->toBe([$this->older->id])
        ->and($own->doctor_id)->toBe($this->visit->doctor_id);
});

it('ACCESS-12: satu pembukaan halaman kunjungan menulis tepat satu catatan view_medical_records tanpa isi klinis', function () {
    $this->actingAs($this->superadmin)->get($this->visitUrl)->assertOk();

    expect(($this->medicalReads)())->toBe([($this->read)($this->visit, null, 'visit_page', $this->patient->id, [$this->visit->id])])
        ->and(($this->logs)())->toHaveCount(1);
    $stored = json_encode(($this->logs)()->sole()->properties);
    foreach ([...SUPERADMIN_READ_SECRETS, 'Gigi hari ini', 'Karies privat'] as $secret) {
        expect($stored)->not->toContain($secret);
    }
});

it('ACCESS-12: membuka halaman yang sama dua kali menulis dua catatan', function () {
    $this->actingAs($this->superadmin)->get($this->visitUrl)->assertOk();
    $this->get($this->visitUrl)->assertOk();

    expect(($this->medicalReads)())->toHaveCount(2);
});

it('ACCESS-07: dokter atau cabang nonaktif tetap terbaca Superadmin', function () {
    $this->rina->doctor()->sole()->update(['is_active' => false]);
    DoctorBranch::query()->where('doctor_id', $this->visit->doctor_id)->update(['is_active' => false]);
    $this->east->update(['is_active' => false]);

    $this->actingAs($this->superadmin)->get($this->visitUrl)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('medicalRecord.diagnosis', 'Diagnosis privat'));

    expect(($this->medicalReads)())->toHaveCount(1);
});

it('ACCESS-07: kunjungan tanpa catatan medis tetap dicatat; kunjungan yang tidak ada 404 tanpa catatan', function () {
    $this->actingAs($this->superadmin)->get('/staff/visits/'.$this->older->id)->assertOk();
    expect(($this->medicalReads)())->toBe([($this->read)($this->older, null, 'visit_page', $this->patient->id, [$this->older->id])]);

    $this->get('/staff/visits/999999')->assertNotFound();
    expect(($this->logs)())->toHaveCount(1);
});

// ---------------------------------------------------------------- profil pasien

it('ACCESS-07, ACCESS-12: tab Lampiran profil pasien terisi dan dicatat satu kali dengan kunjungan baris yang dikirim', function () {
    $older = ($this->attach)($this->older, 'Foto lama');

    $props = $this->actingAs($this->superadmin)->get($this->patientUrl.'?tab=files')->assertOk()->inertiaProps();

    expect(array_column($props['files']['data'], 'id'))->toEqualCanonicalizing([$this->media->id, $older->id])
        ->and($props['can_view_files'])->toBeTrue()
        ->and($props['can_view_clinical'])->toBeTrue()
        ->and(($this->medicalReads)())->toBe([($this->read)(null, $this->patient, 'patient_files', $this->patient->id, [$this->older->id, $this->visit->id])])
        ->and(($this->logs)())->toHaveCount(1);
});

it('ACCESS-12: cari dan halaman 2 di tab Lampiran masing-masing satu catatan, visit_ids hanya baris pada halaman itu', function () {
    ($this->attach)($this->older, 'Foto lama');
    $this->actingAs($this->superadmin);

    $this->get($this->patientUrl.'?tab=files&q=Foto')->assertOk();
    $this->get($this->patientUrl.'?tab=files&per_page=10&page=2')->assertOk();

    expect(($this->medicalReads)())->toBe([
        ($this->read)(null, $this->patient, 'patient_files', $this->patient->id, [$this->older->id]),
        ($this->read)(null, $this->patient, 'patient_files', $this->patient->id, []),
    ]);
});

it('ACCESS-07, ACCESS-12: tab Kontrol profil pasien terisi tanpa hak ubah dan dicatat satu kali', function () {
    FollowUp::factory()->create(['visit_id' => $this->visit->id, 'note' => 'Saran kedua']);

    $props = $this->actingAs($this->superadmin)->get($this->patientUrl.'?tab=follow-ups')->assertOk()->inertiaProps();

    expect(array_column($props['follow_ups']['data'], 'note'))->toBe(['Saran kedua', 'Saran privat'])
        ->and(array_column($props['follow_ups']['data'], 'can_update'))->toBe([false, false])
        ->and(($this->medicalReads)())->toBe([($this->read)(null, $this->patient, 'patient_follow_ups', $this->patient->id, [$this->visit->id])])
        ->and(($this->logs)())->toHaveCount(1);
});

it('ACCESS-12: tab Lampiran dan Kontrol pasien tanpa data tetap dicatat dengan visit_ids kosong', function (string $tab, string $source) {
    $patient = Patient::factory()->create(['name' => 'Pasien Kosong']);

    $this->actingAs($this->superadmin)->get('/staff/patients/'.$patient->id.'?tab='.$tab)->assertOk();

    expect(($this->medicalReads)())->toBe([($this->read)(null, $patient, $source, $patient->id, [])]);
})->with([['files', 'patient_files'], ['follow-ups', 'patient_follow_ups']]);

it('D-341, ACCESS-12: tab Kunjungan, Ringkasan, dan daftar pasien terisi bagi Superadmin tanpa catatan baca', function () {
    $this->actingAs($this->superadmin);

    $visits = $this->get($this->patientUrl.'?tab=visits')->assertOk()->inertiaProps('visits');
    $summary = $this->get($this->patientUrl)->assertOk()->inertiaProps('summary');
    $patients = $this->get('/staff/patients?q=Budi')->assertOk()->inertiaProps();

    expect(array_column($visits['data'], 'id'))->toBe([$this->visit->id, $this->older->id])
        ->and(array_column($summary['recent_visits'], 'id'))->toBe([$this->visit->id, $this->older->id])
        ->and($patients['can_view_clinical'])->toBeTrue()
        ->and($patients['patients']['data'][0]['last_visit']['started_at'])->toBe($this->visit->started_at->toISOString());
    $this->assertDatabaseCount('activity_log', 0);
});

// ---------------------------------------------------------------- permintaan perubahan

it('ACCESS-07, ACCESS-12: daftar permintaan perubahan memuat semua cabang tanpa hak setujui, satu catatan tanpa subjek', function () {
    $otherRecord = MedicalRecord::factory()->create(['visit_id' => $this->older->id]);
    $other = MedicalChangeRequest::factory()->create(['medical_record_id' => $otherRecord->id, 'status' => ChangeRequestStatus::Pending]);

    $rows = $this->actingAs($this->superadmin)->get('/staff/change-requests')->assertOk()->inertiaProps('changeRequests.data');

    expect(array_column($rows, 'id'))->toEqualCanonicalizing([$this->changeRequest->id, $other->id])
        ->and(array_column($rows, 'can'))->toBe([['approve' => false, 'reject' => false], ['approve' => false, 'reject' => false]])
        ->and(($this->medicalReads)())->toBe([($this->read)(null, null, 'change_requests', null, [$this->older->id, $this->visit->id])])
        ->and(($this->logs)())->toHaveCount(1);
});

it('ACCESS-12: daftar permintaan perubahan yang kosong tetap dicatat', function () {
    $this->actingAs($this->superadmin)->get('/staff/change-requests?status=completed')->assertOk();

    expect(($this->medicalReads)())->toBe([($this->read)(null, null, 'change_requests', null, [])]);
});

// ---------------------------------------------------------------- kalender

it('D-311, ACCESS-12: riwayat kunjungan di kalender mengirim isi dan dicatat satu kali', function () {
    $current = ($this->visitBy)($this->rina, $this->east, '2036-11-10 02:00:00');

    $json = $this->actingAs($this->superadmin)->getJson('/staff/calendar/appointments/'.$current->appointment_id.'/visit-history')->assertOk()->json();

    expect(array_column($json['visits'], 'id'))->toBe([$this->visit->id, $this->older->id])
        ->and($json['visits'][0]['record']['diagnosis'])->toBe('Diagnosis privat')
        ->and(($this->medicalReads)())->toBe([($this->read)(null, $this->patient, 'calendar_history', $this->patient->id, [$this->older->id, $this->visit->id])])
        ->and(($this->logs)())->toHaveCount(1);
});

it('D-308, ACCESS-12: detail kalender tidak mengirim isi wizard ke Superadmin, visit_url tetap ada, tanpa catatan', function () {
    $response = $this->actingAs($this->superadmin)->getJson('/staff/calendar/appointments/'.$this->calendarAppointmentId)->assertOk();

    $response->assertJsonPath('visit_url', $this->visitUrl)
        ->assertJsonPath('wizard.active', false)
        ->assertJsonPath('wizard.reason', 'Anda tidak punya akses ke kunjungan ini.')
        ->assertJsonPath('wizard.record', null)
        ->assertJsonPath('wizard.files', []);
    foreach (['Keluhan privat', 'Diagnosis privat', 'Catatan internal privat', 'Lampiran privat', 'Saran privat'] as $secret) {
        expect($response->getContent())->not->toContain($secret);
    }
    $this->assertDatabaseCount('activity_log', 0);
});

// ---------------------------------------------------------------- unduh dan cetak

it('D-185: Superadmin mengunduh lampiran dengan satu catatan unduhan, tanpa catatan baca kedua', function () {
    $this->actingAs($this->superadmin)->get('/files/'.$this->media->id.'/download')->assertOk();

    expect(($this->logs)()->pluck('description')->all())->toBe(['download_medical_file'])
        ->and(($this->logs)()->sole()->causer_id)->toBe($this->superadmin->id);
});

it('D-181: Superadmin mencetak PDF ringkasan dengan satu catatan cetak, tanpa catatan baca kedua', function () {
    $this->actingAs($this->superadmin)->get($this->visitUrl.'/summary.pdf')->assertOk();

    expect(($this->logs)()->pluck('description')->all())->toBe(['print_visit_summary'])
        ->and(($this->logs)()->sole()->causer_id)->toBe($this->superadmin->id);
});

it('04-security-privacy §Audit, ACCESS-12: gagal menulis log menggagalkan pembukaan data medis', function (string $path) {
    $urls = [
        'halaman kunjungan' => $this->visitUrl,
        'tab lampiran' => $this->patientUrl.'?tab=files',
        'tab kontrol' => $this->patientUrl.'?tab=follow-ups',
        'daftar permintaan perubahan' => '/staff/change-requests',
        'riwayat kalender' => '/staff/calendar/appointments/'.$this->calendarAppointmentId.'/visit-history',
        'unduh lampiran' => '/files/'.$this->media->id.'/download',
        'cetak PDF' => $this->visitUrl.'/summary.pdf',
    ];
    $this->withoutExceptionHandling();
    Activity::creating(fn () => throw new RuntimeException('log gagal'));
    try {
        expect(fn () => $this->actingAs($this->superadmin)->get($urls[$path]))->toThrow(RuntimeException::class, 'log gagal');
    } finally {
        Activity::flushEventListeners();
    }
    $this->assertDatabaseCount('activity_log', 0);
})->with(['halaman kunjungan', 'tab lampiran', 'tab kontrol', 'daftar permintaan perubahan', 'riwayat kalender', 'unduh lampiran', 'cetak PDF']);

// ---------------------------------------------------------------- permintaan ulang sebagian

it('ACCESS-12: permintaan yang hanya meminta notifikasi tidak mengirim data medis dan tidak dicatat', function (string $path) {
    $url = ['halaman kunjungan' => $this->visitUrl, 'tab lampiran' => $this->patientUrl.'?tab=files',
        'daftar permintaan perubahan' => '/staff/change-requests'][$path];
    $component = ['halaman kunjungan' => 'staff/visits/show', 'tab lampiran' => 'staff/patients/show',
        'daftar permintaan perubahan' => 'staff/change-requests/index'][$path];

    $response = $this->actingAs($this->superadmin)->get($url, [
        'X-Inertia' => 'true', 'X-Inertia-Version' => $this->version, 'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => 'notifications',
    ])->assertOk();

    expect($response->json('component'))->toBe($component)
        ->and(array_keys($response->json('props')))->toContain('notifications');
    foreach (['Keluhan privat', 'Diagnosis privat', 'Catatan internal privat', 'Lampiran privat', 'Saran privat', 'Budi Santoso'] as $secret) {
        expect($response->getContent())->not->toContain($secret);
    }
    $this->assertDatabaseCount('activity_log', 0);
})->with(['halaman kunjungan', 'tab lampiran', 'daftar permintaan perubahan']);

it('ACCESS-12: header permintaan sebagian yang tidak tepat tetap dianggap membuka data dan dicatat', function (string $component, ?string $only, ?string $except) {
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->version, 'X-Inertia-Partial-Component' => $component];
    if ($only !== null) {
        $headers['X-Inertia-Partial-Data'] = $only;
    }
    if ($except !== null) {
        $headers['X-Inertia-Partial-Except'] = $except;
    }

    $this->actingAs($this->superadmin)->get($this->visitUrl, $headers)->assertOk();

    expect(($this->medicalReads)())->toBe([($this->read)($this->visit, null, 'visit_page', $this->patient->id, [$this->visit->id])]);
})->with([
    'komponen lain' => ['staff/patients/show', 'notifications', null],
    'dua prop' => ['staff/visits/show', 'notifications,medicalRecord', null],
    'prop klinis' => ['staff/visits/show', 'medicalRecord.diagnosis', null],
    'daftar kosong' => ['staff/visits/show', '', null],
    'tanpa daftar' => ['staff/visits/show', null, null],
    'dengan except' => ['staff/visits/show', 'notifications', 'medicalRecord'],
]);

// ---------------------------------------------------------------- akun ganda dan izin

it('ACCESS-07: Superadmin yang juga dokter atau asisten membaca semua kunjungan dengan view_medical_records, bukan view_cross_doctor_history', function (string $extraRole) {
    if ($extraRole === 'doctor') {
        $this->superadmin->assignRole('doctor');
        $doctor = Doctor::factory()->for($this->superadmin)->create();
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->east->id]);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $doctor->id, 'branch_id' => $this->east->id]);
    } else {
        $this->superadmin->assignRole($extraRole);
    }

    $this->actingAs($this->superadmin)->get($this->visitUrl)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('medicalRecord.internal_note', 'Catatan internal privat'));

    expect(($this->logs)()->pluck('description')->all())->toBe(['view_medical_records']);
})->with(['doctor', 'assistant', 'patient']);

it('ACCESS-07, D-188: Superadmin yang juga dokter tetap tidak bisa mengubah apa pun di kunjungannya sendiri', function (string $action) {
    $this->superadmin->assignRole('doctor');
    $this->superadmin->givePermissionTo(['medical-records.edit', 'medical-records.request-change', 'medical-files.manage']);
    $doctor = Doctor::factory()->for($this->superadmin)->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->east->id]);
    $own = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $doctor->id, 'branch_id' => $this->east->id]);
    $ownRecord = MedicalRecord::factory()->create(['visit_id' => $own->id, 'diagnosis' => 'Diagnosis sendiri']);
    $ownMedia = ($this->attach)($own, 'Lampiran sendiri');
    $url = '/staff/visits/'.$own->id;
    [$method, $target, $body] = [
        'simpan catatan' => ['PATCH', $url.'/medical-record', ['diagnosis' => 'Diubah', 'base_version' => 0]],
        'simpan odontogram' => ['PUT', $url.'/odontogram', ['entries' => [], 'base_version' => 0]],
        'simpan gigi periodontal' => ['PUT', $url.'/periodontal/16', ['sites' => [['site' => 'mid_buccal', 'probing_depth_mm' => 4]], 'base_version' => 0]],
        'ubah jenis gigi' => ['PUT', $url.'/dentition', ['dentition' => 'mixed']],
        'ubah visibilitas' => ['PUT', $url.'/medical-record/visibility', ['field' => 'diagnosis', 'is_visible_to_patient' => true]],
        'buat tindak lanjut' => ['POST', $url.'/follow-ups', ['note' => 'Dicoba']],
        'unggah lampiran' => ['POST', $url.'/files', ['files' => []]],
    ][$action];
    $this->actingAs($this->superadmin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('medicalRecord.diagnosis', 'Diagnosis sendiri')->where('can_manage_files', false)->where('can_view_files', true)
        ->where('can.update_medical_record', false)->where('odontogram.can.update', false));
    $before = $ownRecord->refresh()->getRawOriginal();

    $this->json($method, $target, $body)->assertForbidden();

    expect($ownRecord->refresh()->getRawOriginal())->toBe($before)
        ->and($ownMedia->refresh()->getCustomProperty('visible_to_patient'))->toBeFalse()
        ->and($this->patient->refresh()->dentitionPreference)->toBeNull();
    $this->assertDatabaseCount('odontogram_entries', 2);
    $this->assertDatabaseCount('periodontal_measurements', 1);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('follow_ups', 1);
    $this->assertDatabaseCount('media', 2);
})->with(['simpan catatan', 'simpan odontogram', 'simpan gigi periodontal', 'ubah jenis gigi', 'ubah visibilitas', 'buat tindak lanjut', 'unggah lampiran']);

it('ACCESS-07: role superadmin tanpa permission medical-records.view tidak membaca apa pun dan tidak menulis catatan', function () {
    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');
    $this->actingAs($this->superadmin->fresh());

    $this->get($this->visitUrl)->assertForbidden()->assertDontSee('Diagnosis privat');
    $this->get('/staff/change-requests')->assertForbidden();
    $this->getJson('/staff/calendar/appointments/'.$this->calendarAppointmentId.'/visit-history')->assertForbidden();
    $this->get('/files/'.$this->media->id.'/download')->assertForbidden();
    $this->get($this->visitUrl.'/summary.pdf')->assertForbidden();
    $this->get($this->patientUrl.'?tab=files')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('files', null)->where('follow_ups', null)->where('visits', null)->where('can_view_files', false)->where('can_view_clinical', false));
    $this->assertDatabaseCount('activity_log', 0);
});

it('ACCESS-07, ACCESS-12: akun yang tidak berhak tetap ditolak di setiap jalur baca', function (string $actor) {
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->doctor()->sole()->id, 'branch_id' => $this->east->id]);
    $user = match ($actor) {
        'admin cabang' => User::factory()->withCurrentConsent()->adminOf($this->east)->create(),
        'asisten di luar praktik' => User::factory()->withCurrentConsent()
            ->assistantOf($otherDoctor->doctor()->sole(), $this->east)->create()->assignRole('assistant'),
        'dokter yang tidak pernah menangani' => $otherDoctor,
        'pasien' => User::factory()->withCurrentConsent()->create()->assignRole('patient'),
    };
    $this->actingAs($user);

    foreach ([$this->visitUrl, $this->visitUrl.'/summary.pdf', '/files/'.$this->media->id.'/download'] as $url) {
        expect($this->get($url)->assertDontSee('Diagnosis privat')->status())->toBeIn([403, 404]);
    }
    $history = $this->getJson('/staff/calendar/appointments/'.$this->calendarAppointmentId.'/visit-history');
    expect($history->status())->toBeIn([200, 403, 404]);
    expect($history->getContent())->not->toContain('Diagnosis privat')->not->toContain('Keluhan privat');
    foreach (['files', 'follow-ups'] as $tab) {
        expect($this->get($this->patientUrl.'?tab='.$tab)->getContent())->not->toContain('Lampiran privat')->not->toContain('Saran privat');
    }
    expect($this->get('/staff/change-requests')->assertDontSee('Diagnosis privat')->status())->toBeIn([200, 403]);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['admin cabang', 'asisten di luar praktik', 'dokter yang tidak pernah menangani', 'pasien']);
