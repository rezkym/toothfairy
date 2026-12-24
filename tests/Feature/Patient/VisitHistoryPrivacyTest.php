<?php

// Bagian Resource [D-36]: serialisasi PatientVisitResource langsung. Bagian HTTP portal (D-191) ada di bagian bawah file ini.

use App\Http\Resources\PatientVisitResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\FollowUp;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\MedicalRecordVisibility;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $owner = User::factory()->doctor()->create();
    $this->doctor = $owner->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->record = MedicalRecord::factory()->create([
        'visit_id' => $this->visit->id, 'complaint' => 'Keluhan fiktif', 'findings' => 'Hasil fiktif', 'diagnosis' => 'Diagnosis fiktif',
        'treatment' => 'Tindakan fiktif', 'medication' => 'Resep fiktif', 'summary' => 'Ringkasan fiktif',
        'recommendation' => 'Rekomendasi fiktif', 'internal_note' => 'Catatan privat fiktif', 'version' => 4,
    ]);
    $this->serialize = fn (): array => (new PatientVisitResource(Visit::query()->with(['patient', 'doctor', 'branch'])->findOrFail($this->visit->id)))->resolve();
    $this->show = fn (string $field, bool $visible) => MedicalRecordVisibility::factory()->create([
        'medical_record_id' => $this->record->id, 'field_key' => $field, 'is_visible_to_patient' => $visible,
    ]);
    // D-192 (d2): `code` dan `symbol` kondisi ikut ke entri pasien agar singkatan portal sama dengan D-180 b (domains/07-odontogram/spec.md §6.7);
    // D-228 (f): `color` klinik ikut untuk garis penanda tombol gigi dan kotak legenda (D-220 (7)).
    $this->caries = ToothCondition::factory()->create(['label' => 'Karies (berlubang)', 'code' => 'caries', 'symbol' => null, 'color' => null]);
    $this->filling = ToothCondition::factory()->create(['label' => 'Tambalan', 'code' => 'filling', 'symbol' => 'TB', 'color' => '#D97706']);
    $this->tooth = fn (int $number, ?string $surface, ToothCondition $condition, ?string $note = null, bool $superseded = false) => OdontogramEntry::factory()
        ->state(['visit_id' => $this->visit->id, 'tooth_number' => $number, 'surface' => $surface, 'tooth_condition_id' => $condition->id, 'note' => $note])
        ->when($superseded, fn ($factory) => $factory->superseded())->create();
});

it('MED-09, DL-32: bentuk whitelist tepat, tanpa ID internal, kolom teknis, versi, atau No. RM', function () {
    $data = ($this->serialize)();
    expect(array_keys($data))->toBe(['id', 'patient_name', 'doctor_name', 'branch_name', 'branch_timezone', 'started_at', 'fields', 'odontogram'])
        ->and($data['id'])->toBe($this->visit->id)
        ->and($data['patient_name'])->toBe($this->visit->patient->name)
        ->and($data['doctor_name'])->toBe('drg. Rina')
        ->and($data['branch_name'])->toBe('Cabang Utama')
        ->and($data['branch_timezone'])->toBe('Asia/Jakarta')
        ->and($data['started_at'])->toBe($this->visit->started_at->toISOString());
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain($this->visit->patient->medical_record_number)->not->toContain('"version"')
        ->not->toContain('updated_by_user_id')->not->toContain('created_at')->not->toContain('record_id');
});

it('MED-09, TC-30, D-181: internal_note (key dan nilai) tidak pernah ada, walau record berisi dan override menandainya terlihat', function () {
    ($this->show)('internal_note', true);
    $data = ($this->serialize)();
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain('internal_note')->not->toContain('Catatan privat fiktif')->not->toContain('Catatan internal')
        ->and(array_column($data['fields'], 'key'))->not->toContain('internal_note');
});

it('MED-08, DL-26, domains/06-clinical-records/spec.md §6: tanpa baris visibilitas hanya summary dan recommendation terlihat, urut domains/06-clinical-records/spec.md §6, field tersembunyi tidak ikut', function () {
    $data = ($this->serialize)();
    expect($data['fields'])->toBe([
        ['key' => 'summary', 'label' => 'Ringkasan pemeriksaan', 'value' => 'Ringkasan fiktif'],
        ['key' => 'recommendation', 'label' => 'Rekomendasi perawatan', 'value' => 'Rekomendasi fiktif'],
    ]);
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    foreach (['Keluhan fiktif', 'Hasil fiktif', 'Diagnosis fiktif', 'Tindakan fiktif', 'Resep fiktif'] as $hidden) {
        expect($json)->not->toContain($hidden);
    }
});

it('MED-08: baris visibilitas menimpa default, field yang ditandai terlihat ikut sesuai urutan domains/06-clinical-records/spec.md §6', function () {
    ($this->show)('diagnosis', true);
    ($this->show)('complaint', true);
    ($this->show)('summary', false);
    $data = ($this->serialize)();
    expect(array_column($data['fields'], 'key'))->toBe(['complaint', 'diagnosis', 'recommendation'])
        ->and($data['fields'][0])->toBe(['key' => 'complaint', 'label' => 'Keluhan', 'value' => 'Keluhan fiktif']);
    expect(json_encode($data, JSON_THROW_ON_ERROR))->not->toContain('Ringkasan fiktif');
});

it('MED-08: field terlihat yang kosong tetap muncul dengan value null, baris dari record lain tidak berpengaruh', function () {
    $this->record->update(['recommendation' => null]);
    MedicalRecordVisibility::factory()->create(['field_key' => 'diagnosis', 'is_visible_to_patient' => true]);
    $data = ($this->serialize)();
    expect($data['fields'])->toBe([
        ['key' => 'summary', 'label' => 'Ringkasan pemeriksaan', 'value' => 'Ringkasan fiktif'],
        ['key' => 'recommendation', 'label' => 'Rekomendasi perawatan', 'value' => null],
    ]);
});

it('MED-02, domains/06-clinical-records/spec.md §6: kunjungan tanpa catatan medis tetap menampilkan data selalu-terlihat dengan fields kosong dan odontogram null', function () {
    $this->record->delete();
    $data = ($this->serialize)();
    expect($data['fields'])->toBe([])->and($data['odontogram'])->toBeNull()
        ->and($data['doctor_name'])->toBe('drg. Rina')->and($data['started_at'])->toBe($this->visit->started_at->toISOString());
});

it('ODONTO-07, D-36: odontogram tersembunyi secara default walau kunjungan punya entri aktif', function () {
    ($this->tooth)(16, 'occlusal', $this->caries, 'Lubang dalam');
    $data = ($this->serialize)();
    expect($data['odontogram'])->toBeNull();
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain('Karies')->not->toContain('Lubang dalam');
});

it('ODONTO-07, D-36: odontogram yang ditandai tersembunyi tetap null', function () {
    ($this->tooth)(16, null, $this->caries);
    ($this->show)('odontogram', false);
    expect(($this->serialize)()['odontogram'])->toBeNull();
});

// Harapan bentuk "tepat" D-181 diubah atas izin D-192 (d2): + `condition_code` dan `symbol` (lama: lima key tanpa keduanya);
// lalu atas izin D-228 (h): + `color` (lama: tujuh key tanpa `color`).
it('ODONTO-07, D-36, D-179, D-192, D-228: odontogram terlihat mengirim hanya entri aktif berlabel (+ kode, simbol, dan warna kondisi) dalam urutan kanonik, tanpa ID teknis', function () {
    ($this->show)('odontogram', true);
    ($this->tooth)(26, 'mesial', $this->filling);
    ($this->tooth)(16, 'occlusal', $this->caries, 'Lubang dalam');
    ($this->tooth)(16, null, $this->filling);
    ($this->tooth)(11, 'distal', $this->caries, 'Entri lama privat', true);
    $data = ($this->serialize)();
    expect($data['odontogram'])->toBe(['entries' => [
        ['tooth_number' => 16, 'surface' => null, 'surface_label' => 'Seluruh gigi', 'condition_label' => 'Tambalan', 'condition_code' => 'filling', 'symbol' => 'TB', 'color' => '#D97706', 'note' => null],
        ['tooth_number' => 16, 'surface' => 'occlusal', 'surface_label' => 'Oklusal/Insisal', 'condition_label' => 'Karies (berlubang)', 'condition_code' => 'caries', 'symbol' => null, 'color' => null, 'note' => 'Lubang dalam'],
        ['tooth_number' => 26, 'surface' => 'mesial', 'surface_label' => 'Mesial', 'condition_label' => 'Tambalan', 'condition_code' => 'filling', 'symbol' => 'TB', 'color' => '#D97706', 'note' => null],
    ]]);
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain('Entri lama privat')->not->toContain('tooth_condition_id')->not->toContain('recorded_by')->not->toContain('superseded');
});

it('ODONTO-07: odontogram terlihat tanpa entri aktif mengirim daftar kosong, entri kunjungan lain tidak ikut', function () {
    ($this->show)('odontogram', true);
    OdontogramEntry::factory()->create(['tooth_number' => 11, 'tooth_condition_id' => $this->caries->id, 'note' => 'Kunjungan lain privat']);
    $data = ($this->serialize)();
    expect($data['odontogram'])->toBe(['entries' => []]);
    expect(json_encode($data, JSON_THROW_ON_ERROR))->not->toContain('Kunjungan lain privat');
});

// Bagian HTTP portal [D-191, MT-T6.9-01, MED-11, TC-30]: `patient/visits/index` dan `patient/visits/show`.
const PORTAL_LIST_KEYS = ['id', 'patient_name', 'doctor_name', 'branch_name', 'branch_timezone', 'started_at'];

/** Akun pasien dengan dirinya sendiri dan satu anak, plus pembuat kunjungan untuk dokter test. @return array{User, Patient, Patient, Closure} */
function portalHistoryFixture(object $test): array
{
    $parent = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    $self = Patient::query()->where('account_user_id', $parent->id)->sole();
    $child = Patient::factory()->create(['account_user_id' => $parent->id, 'name' => 'Anak Pertama']);
    $visitFor = fn (Patient $patient, string $startedAt, array $attributes = []): Visit => Visit::factory()->create([
        'patient_id' => $patient->id, 'doctor_id' => $test->doctor->id, 'branch_id' => $test->branch->id, 'started_at' => $startedAt, ...$attributes,
    ]);

    return [$parent, $self, $child, $visitFor];
}

it('MED-11, D-191 (a): daftar memuat kunjungan semua anggota akun, termasuk yang belum selesai, terbaru dulu, dengan key whitelist tepat', function () {
    $this->withoutVite();
    [$parent, $self, $child, $visitFor] = portalHistoryFixture($this);
    $old = $visitFor($self, '2036-01-01 03:00:00', ['finished_at' => '2036-01-01 04:00:00']);
    $mid = $visitFor($child, '2036-02-01 03:00:00');
    $same = $visitFor($self, '2036-02-01 03:00:00');
    $stranger = Patient::factory()->create(['account_user_id' => User::factory()->create()->id, 'name' => 'Pasien Akun Lain']);
    $visitFor($stranger, '2036-03-01 03:00:00');
    $this->visit->patient->update(['name' => 'Pasien Tanpa Akun']);

    $props = $this->actingAs($parent)->get('/visits')->assertOk()->assertDontSee('Pasien Akun Lain')->assertDontSee('Pasien Tanpa Akun')
        ->assertInertia(fn (Assert $page) => $page->component('patient/visits/index', false)->has('visits')->has('members')->has('filters'))->inertiaProps();

    expect(array_column($props['visits']['data'], 'id'))->toBe([$same->id, $mid->id, $old->id])
        ->and($props['visits']['data'][1])->toBe([
            'id' => $mid->id, 'patient_name' => 'Anak Pertama', 'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama',
            'branch_timezone' => 'Asia/Jakarta', 'started_at' => '2036-02-01T03:00:00.000000Z',
        ])
        ->and(array_keys($props['visits']['data'][0]))->toBe(PORTAL_LIST_KEYS)
        ->and($props['members'])->toBe([['id' => $child->id, 'name' => 'Anak Pertama'], ['id' => $self->id, 'name' => 'Budi Pemilik']])
        ->and($props['filters'])->toBe(['patient' => null, 'q' => null]);
});

it('MED-09, TC-30, D-191 (a): daftar tidak memuat internal_note, field catatan, odontogram, atau ID dokter, pasien, dan cabang', function () {
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    MedicalRecord::factory()->create(['visit_id' => $mine->id, 'diagnosis' => 'Diagnosis fiktif', 'summary' => 'Ringkasan fiktif', 'internal_note' => 'Catatan privat fiktif']);
    $json = json_encode($this->actingAs($parent)->get('/visits')->assertOk()->inertiaProps(), JSON_THROW_ON_ERROR);
    foreach (['internal_note', 'Catatan privat fiktif', 'Diagnosis fiktif', 'Ringkasan fiktif', 'odontogram', 'fields', 'doctor_id', 'patient_id', 'branch_id', 'medical_record_number'] as $forbidden) {
        expect($json)->not->toContain($forbidden);
    }
});

it('MED-11, D-191 (a): filter ?patient= hanya anggota akun; anggota luar akun atau bukan angka 404', function () {
    $this->withoutVite();
    [$parent, $self, $child, $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    $childs = $visitFor($child, '2036-02-01 03:00:00');
    $stranger = Patient::factory()->create(['account_user_id' => User::factory()->create()->id]);
    $visitFor($stranger, '2036-03-01 03:00:00');

    $props = $this->actingAs($parent)->get('/visits?patient='.$child->id)->assertOk()->inertiaProps();
    expect(array_column($props['visits']['data'], 'id'))->toBe([$childs->id])->and($props['filters'])->toBe(['patient' => $child->id, 'q' => null])
        ->and(array_column($props['members'], 'id'))->toBe([$child->id, $self->id]);
    expect(array_column($this->get('/visits?patient='.$self->id)->inertiaProps('visits.data'), 'id'))->toBe([$mine->id]);
    $this->get('/visits?patient='.$stranger->id)->assertNotFound();
    $this->get('/visits?patient='.($stranger->id + 1000))->assertNotFound();
    $this->get('/visits?patient=abc')->assertNotFound();
});

it('MED-11, TC-30, D-191 (a): detail memuat PatientVisitResource, lampiran terlihat, dan jadwal kontrol kunjungan itu saja', function () {
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    MedicalRecord::factory()->create(['visit_id' => $mine->id, 'complaint' => 'Keluhan fiktif', 'diagnosis' => 'Diagnosis fiktif', 'summary' => 'Ringkasan fiktif', 'recommendation' => 'Rekomendasi fiktif', 'internal_note' => 'Catatan privat fiktif']);

    $props = $this->actingAs($parent)->get('/visits/'.$mine->id)->assertOk()->assertDontSee('Catatan privat fiktif')->assertDontSee('Diagnosis fiktif')
        ->assertInertia(fn (Assert $page) => $page->component('patient/visits/show', false)->has('visit')->has('files')->has('follow_ups'))->inertiaProps();

    expect(array_keys($props['visit']))->toBe(['id', 'patient_name', 'doctor_name', 'branch_name', 'branch_timezone', 'started_at', 'fields', 'odontogram'])
        ->and($props['visit']['id'])->toBe($mine->id)->and($props['visit']['patient_name'])->toBe('Budi Pemilik')
        ->and(array_column($props['visit']['fields'], 'key'))->toBe(['summary', 'recommendation'])
        ->and($props['visit']['odontogram'])->toBeNull()
        ->and($props['files'])->toBe([])->and($props['follow_ups'])->toBe([]);
    $json = json_encode($props, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain('internal_note')->not->toContain('Keluhan fiktif')->not->toContain('Diagnosis fiktif');
});

// Harapan entri diubah atas izin D-192 (d2): + `condition_code` dan `symbol`; lalu atas izin D-228 (h): + `color`.
it('ODONTO-07, D-191 (a): odontogram di detail tersembunyi secara default dan hanya entri aktif bila ditandai terlihat', function () {
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    $record = MedicalRecord::factory()->create(['visit_id' => $mine->id]);
    $caries = $this->caries;
    OdontogramEntry::factory()->create(['visit_id' => $mine->id, 'patient_id' => $self->id, 'tooth_number' => 16, 'surface' => 'occlusal', 'tooth_condition_id' => $caries->id, 'note' => 'Lubang dalam']);
    OdontogramEntry::factory()->superseded()->create(['visit_id' => $mine->id, 'patient_id' => $self->id, 'tooth_number' => 11, 'tooth_condition_id' => $caries->id, 'note' => 'Entri lama privat']);

    $this->actingAs($parent)->get('/visits/'.$mine->id)->assertOk()->assertDontSee('Lubang dalam')
        ->assertInertia(fn (Assert $page) => $page->where('visit.odontogram', null));
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'odontogram', 'is_visible_to_patient' => true]);
    $this->get('/visits/'.$mine->id)->assertOk()->assertDontSee('Entri lama privat')->assertInertia(fn (Assert $page) => $page->where('visit.odontogram', ['entries' => [[
        'tooth_number' => 16, 'surface' => 'occlusal', 'surface_label' => 'Oklusal/Insisal', 'condition_label' => 'Karies (berlubang)', 'condition_code' => 'caries', 'symbol' => null, 'color' => null, 'note' => 'Lubang dalam',
    ]]]));
});

it('FILE-05, TC-30, D-191 (a): detail hanya mengirim lampiran yang ditandai terlihat, terbaru dulu, tanpa path atau penanda visibilitas', function () {
    Storage::fake('medical');
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    $other = $visitFor($self, '2036-02-01 03:00:00');
    $attach = function (Visit $visit, string $name, string $createdAt, mixed $visible) {
        $media = $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName($name)->usingFileName(Str::random(40).'.pdf')
            ->withCustomProperties(['uploaded_by_user_id' => 1, 'visible_to_patient' => $visible])->toMediaCollection('medical_files');
        $media->forceFill(['created_at' => Carbon::parse($createdAt, 'UTC')])->save();

        return $media;
    };
    $older = $attach($mine, 'Foto rontgen lama', '2036-01-01 05:00:00', true);
    $newer = $attach($mine, 'Foto rontgen baru', '2036-01-01 06:00:00', true);
    $attach($mine, 'Lampiran tersembunyi', '2036-01-01 07:00:00', false);
    $attach($mine, 'Lampiran tanpa penanda tepat', '2036-01-01 08:00:00', 'true');
    $attach($other, 'Lampiran kunjungan lain', '2036-01-01 09:00:00', true);

    $files = $this->actingAs($parent)->get('/visits/'.$mine->id)->assertOk()->assertDontSee('Lampiran tersembunyi')->assertDontSee('Lampiran kunjungan lain')->inertiaProps('files');
    expect(array_column($files, 'id'))->toBe([$newer->id, $older->id])
        ->and($files[0])->toBe([
            'id' => $newer->id, 'name' => 'Foto rontgen baru', 'size' => $newer->size, 'mime_type' => $newer->mime_type,
            'created_at' => '2036-01-01T06:00:00.000000Z', 'download_url' => '/files/'.$newer->id.'/download',
        ]);
    expect(json_encode($files, JSON_THROW_ON_ERROR))->not->toContain('visible_to_patient')->not->toContain('custom_properties')->not->toContain('uploaded_by');
});

it('MED-07, D-189, D-191 (a): detail memuat tindak lanjut kunjungan itu dengan semua status dalam urutan D-189', function () {
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    $other = $visitFor($self, '2036-02-01 03:00:00');
    $late = FollowUp::factory()->create(['visit_id' => $mine->id, 'due_on' => '2036-12-01', 'note' => 'Akhir tahun']);
    $soon = FollowUp::factory()->create(['visit_id' => $mine->id, 'due_on' => '2036-11-20', 'note' => 'Cek tambalan']);
    $done = FollowUp::factory()->create(['visit_id' => $mine->id, 'due_on' => '2036-10-01', 'status' => 'completed']);
    FollowUp::factory()->create(['visit_id' => $other->id, 'note' => 'Kunjungan lain privat']);

    $rows = $this->actingAs($parent)->get('/visits/'.$mine->id)->assertOk()->assertDontSee('Kunjungan lain privat')->inertiaProps('follow_ups');
    expect(array_column($rows, 'id'))->toBe([$soon->id, $late->id, $done->id])
        ->and($rows[0])->toBe([
            'id' => $soon->id, 'patient_name' => 'Budi Pemilik', 'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama',
            'branch_timezone' => 'Asia/Jakarta', 'due_on' => '2036-11-20', 'note' => 'Cek tambalan', 'status' => 'scheduled', 'status_label' => 'Terjadwal',
        ]);
});

it('MED-11, TC-36, domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62), D-191 (a): kunjungan akun lain, tanpa akun, atau hilang 404 tanpa isi klinis; akses hilang setelah pasien pindah akun', function () {
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    $this->record->update(['summary' => 'Ringkasan akun lain']);
    $stranger = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($parent)->get('/visits/'.$this->visit->id)->assertNotFound()->assertDontSee('Ringkasan akun lain');
    $this->get('/visits/'.($mine->id + 1000))->assertNotFound();
    $this->actingAs($stranger)->get('/visits/'.$mine->id)->assertNotFound();
    $self->update(['account_user_id' => $stranger->id]);
    $this->actingAs($parent)->get('/visits/'.$mine->id)->assertNotFound();
    $this->actingAs($stranger)->get('/visits/'.$mine->id)->assertOk();
});

it('MED-11, D-191 (a): tamu ke login; staf, Superadmin, dan pasien tanpa permission booking 403', function () {
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    $this->get('/visits')->assertRedirect('/login');
    $this->get('/visits/'.$mine->id)->assertRedirect('/login');
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $superadmin->givePermissionTo('appointments.book-own');
    $noRole = User::factory()->withCurrentConsent()->create();
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    foreach ([$doctorUser, $assistant, $superadmin, $noRole] as $user) {
        $this->actingAs($user)->get('/visits')->assertForbidden();
        $this->actingAs($user)->get('/visits/'.$mine->id)->assertForbidden();
    }
    Role::findByName('patient')->revokePermissionTo('appointments.book-own');
    app()->make(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($parent)->get('/visits')->assertForbidden();
    $this->get('/visits/'.$mine->id)->assertForbidden();
});

it('MED-11, D-191 (a): membuka riwayat di portal tidak menulis data maupun log', function () {
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    MedicalRecord::factory()->create(['visit_id' => $mine->id]);
    $before = ['records' => MedicalRecord::query()->count(), 'visits' => Visit::query()->count(), 'visibilities' => MedicalRecordVisibility::query()->count()];
    $this->actingAs($parent)->get('/visits')->assertOk();
    $this->get('/visits/'.$mine->id)->assertOk();
    expect(['records' => MedicalRecord::query()->count(), 'visits' => Visit::query()->count(), 'visibilities' => MedicalRecordVisibility::query()->count()])->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

// MED-12, OQ-10, D-194: arahan "minta informasi lengkap ke petugas klinik" adalah teks tetap di tampilan; server tidak mengirim apa pun tambahan.
it('MED-12, TC-30, D-194: detail hanya mengirim visit, files, follow_ups; arahan tidak membuka alur permintaan data dan field tersembunyi tidak ikut terkirim', function () {
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    MedicalRecord::factory()->create(['visit_id' => $mine->id, 'complaint' => 'Keluhan fiktif', 'diagnosis' => 'Diagnosis fiktif', 'summary' => 'Ringkasan fiktif', 'recommendation' => 'Rekomendasi fiktif', 'internal_note' => 'Catatan privat fiktif']);

    $response = $this->actingAs($parent)->get('/visits/'.$mine->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('patient/visits/show', false)->has('visit')->has('files')->has('follow_ups'));
    $props = $response->inertiaProps();

    expect(array_keys($props))->toContain('visit', 'files', 'follow_ups')
        ->and(array_keys($props['visit']))->toBe(['id', 'patient_name', 'doctor_name', 'branch_name', 'branch_timezone', 'started_at', 'fields', 'odontogram'])
        ->and(array_column($props['visit']['fields'], 'key'))->toBe(['summary', 'recommendation']);
    $json = json_encode($props, JSON_THROW_ON_ERROR);
    foreach (['Keluhan fiktif', 'Diagnosis fiktif', 'Catatan privat fiktif', 'internal_note', 'minta ke petugas', 'request', 'permintaan'] as $absent) {
        expect($json)->not->toContain($absent);
    }
    // Tidak ada route permintaan data medis (prosedur formal menunggu OQ-10).
    expect(collect(app('router')->getRoutes()->getRoutes())->map->uri()->filter(fn (string $uri): bool => str_contains($uri, 'data-request') || str_contains($uri, 'information-request')))->toBeEmpty();
});

/*
| Pilihan tindakan dari bank di portal pasien (domains/06-clinical-records/spec.md §4.15, §4.17 D-1026, D-1029): hanya nama salinan,
| hanya bila bagian Tindakan terlihat, dan daftar bank tidak pernah dikirim.
*/

/** Dua pilihan berlaku, satu yang sudah dilepas, dan satu tindakan bank yang tidak dipilih. */
function chooseTreatmentsFor(MedicalRecord $record): void
{
    $filling = Treatment::factory()->create(['name' => 'Tambal gigi']);
    $scaling = Treatment::factory()->create(['name' => 'Scaling']);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $filling->id]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $scaling->id]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => Treatment::factory()->create(['name' => 'Cabut gigi'])->id, 'superseded_at' => now()]);
    Treatment::factory()->create(['name' => 'Konsultasi bank']);
    $filling->update(['name' => 'Tambal gigi komposit', 'is_active' => false]);
}

it('D-1026: butir Tindakan yang terlihat membawa nama salinan pilihan berlaku, tanpa id; butir lain tidak berubah', function () {
    chooseTreatmentsFor($this->record);
    ($this->show)('treatment', true);

    $fields = ($this->serialize)()['fields'];

    expect($fields)->toBe([
        ['key' => 'treatment', 'label' => 'Tindakan', 'value' => 'Tindakan fiktif', 'treatment_choices' => ['Tambal gigi', 'Scaling']],
        ['key' => 'summary', 'label' => 'Ringkasan pemeriksaan', 'value' => 'Ringkasan fiktif'],
        ['key' => 'recommendation', 'label' => 'Rekomendasi perawatan', 'value' => 'Rekomendasi fiktif'],
    ]);
});

it('D-1026: butir Tindakan terlihat tanpa pilihan membawa daftar kosong', function () {
    ($this->show)('treatment', true);

    expect(($this->serialize)()['fields'][0])->toBe(['key' => 'treatment', 'label' => 'Tindakan', 'value' => 'Tindakan fiktif', 'treatment_choices' => []]);
});

it('MED-09, D-1029: pilihan tindakan mengikuti visibilitas bagian Tindakan di halaman pasien, dan daftar bank tidak pernah dikirim', function (bool $visible) {
    $this->withoutVite();
    [$parent, $self, , $visitFor] = portalHistoryFixture($this);
    $mine = $visitFor($self, '2036-01-01 03:00:00');
    $record = MedicalRecord::factory()->create(['visit_id' => $mine->id, 'treatment' => 'gigi 16, komposit']);
    chooseTreatmentsFor($record);
    if ($visible) {
        MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'treatment', 'is_visible_to_patient' => true]);
    }

    $json = json_encode($this->actingAs($parent)->get('/visits/'.$mine->id)->assertOk()->inertiaProps(), JSON_THROW_ON_ERROR);

    expect(str_contains($json, 'Tambal gigi'))->toBe($visible);
    expect(str_contains($json, 'Scaling'))->toBe($visible);
    expect(str_contains($json, 'gigi 16, komposit'))->toBe($visible);
    expect($json)->not->toContain('Cabut gigi');
    expect($json)->not->toContain('Konsultasi bank');
    expect($json)->not->toContain('Tambal gigi komposit');
    expect($json)->not->toContain('treatment_id');
    expect($json)->not->toContain('treatmentOptions');
    expect($json)->not->toContain('treatment_options');
})->with(['terlihat' => [true], 'tersembunyi' => [false]]);
