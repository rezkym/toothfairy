<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// TC-51 [MED-11, domains/06-clinical-records/spec.md §3 ACCESS-12 (dulu Q54), D-191]: dokter membaca riwayat pasien yang pernah ia tangani dari dokter lain, tidak bisa mengubah,
// setiap pembukaan tercatat activitylog `medical-records` / `view_cross_doctor_history`.
const HISTORY_ROW_KEYS = ['id', 'started_at', 'doctor_name', 'branch_name', 'branch_timezone'];

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('medical');
    $this->travelTo(Carbon::parse('2036-11-10 03:00:00', 'UTC'));
    $this->reader = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Dokter Pembaca']);
    $this->readerDoctor = $this->reader->doctor()->sole();
    $this->readerDoctor->update(['display_name' => 'drg. Rina']);
    $this->other = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Dokter Lain']);
    $this->otherDoctor = $this->other->doctor()->sole();
    $this->otherDoctor->update(['display_name' => 'drg. Budi']);
    $this->third = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Dokter Ketiga']);
    $this->thirdDoctor = $this->third->doctor()->sole();
    $this->thirdDoctor->update(['display_name' => 'drg. Cici']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $this->branchTwo = Branch::factory()->create(['name' => 'Cabang Kedua', 'timezone' => 'Asia/Makassar']);
    $this->patient = Patient::factory()->create();
    $this->visitBy = function (User $doctorUser, string $startedAt, ?Branch $branch = null, ?Patient $patient = null, array $attributes = []): Visit {
        $doctor = $doctorUser->doctor()->sole();
        $branch ??= $this->branch;
        DoctorBranch::query()->firstOrCreate(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);

        return Visit::factory()->create([
            'patient_id' => ($patient ?? $this->patient)->id, 'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
            'started_at' => $startedAt, ...$attributes,
        ]);
    };
    $this->caries = ToothCondition::factory()->create(['label' => 'Karies (berlubang)']);
    $this->entry = fn (Visit $visit, int $tooth, array $attributes = []): OdontogramEntry => OdontogramEntry::factory()->create([
        'visit_id' => $visit->id, 'patient_id' => $visit->patient_id, 'tooth_number' => $tooth, 'surface' => null,
        'tooth_condition_id' => $this->caries->id, ...$attributes,
    ]);
    $this->open = fn (User $user, Visit $visit) => $this->actingAs($user)->get('/staff/visits/'.$visit->id);
    $this->logs = fn () => Activity::query()->where('description', 'view_cross_doctor_history')->orderBy('id')->get();
    $this->row = fn (Visit $visit, string $doctorName, string $branchName, string $timezone): array => [
        'id' => $visit->id, 'started_at' => $visit->started_at->toISOString(), 'doctor_name' => $doctorName,
        'branch_name' => $branchName, 'branch_timezone' => $timezone,
    ];
});

it('TC-51, domains/06-clinical-records/spec.md §3 ACCESS-12 (dulu Q54): dokter yang pernah menangani pasien membaca kunjungan dokter lain dengan isi, tanpa catatan internal, tanpa hak ubah', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    MedicalRecord::factory()->create(['visit_id' => $theirs->id, 'diagnosis' => 'Diagnosis dokter lain', 'internal_note' => 'Catatan internal dokter lain', 'version' => 2]);

    $props = ($this->open)($this->reader, $theirs)->assertOk()->assertDontSee('Catatan internal dokter lain')->assertInertia(fn (Assert $page) => $page
        ->component('staff/visits/show', false))->inertiaProps();

    expect($props['visit']['doctor_name'])->toBe('drg. Budi')
        ->and($props['medicalRecord']['diagnosis'])->toBe('Diagnosis dokter lain')
        ->and($props['medicalRecord']['version'])->toBe(2)
        ->and(array_keys($props['medicalRecord']))->toContain('internal_note')
        ->and($props['medicalRecord']['internal_note'])->toBeNull()
        ->and($props['can'])->toBe(['update_medical_record' => false, 'request_change' => false])
        ->and($props['odontogram']['can'])->toBe(['update' => false])
        ->and($props['visibility']['can_update'])->toBeFalse()
        ->and($props['can_update_follow_ups'])->toBeFalse();
});

it('ACCESS-12, domains/06-clinical-records/backend.md §4.1: dokter yang belum pernah menangani pasien itu 404 tanpa isi klinis dan tanpa log, walau pernah menangani pasien lain', function () {
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    MedicalRecord::factory()->create(['visit_id' => $theirs->id, 'diagnosis' => 'Diagnosis dokter lain']);
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00', null, Patient::factory()->create());

    ($this->open)($this->reader, $theirs)->assertNotFound()->assertDontSee('Diagnosis dokter lain');
    expect(($this->logs)())->toHaveCount(0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-191: "pernah menangani" cukup satu kunjungan, tanpa batas cabang, tanggal, atau status', function (string $case) {
    $theirs = ($this->visitBy)($this->other, '2036-06-01 03:00:00');
    match ($case) {
        'belum selesai' => ($this->visitBy)($this->reader, '2036-06-02 03:00:00', null, null, ['finished_at' => null]),
        'sudah selesai' => ($this->visitBy)($this->reader, '2036-06-02 03:00:00', null, null, ['finished_at' => '2036-06-02 04:00:00']),
        'cabang lain' => ($this->visitBy)($this->reader, '2036-06-02 03:00:00', $this->branchTwo),
        'lebih baru' => ($this->visitBy)($this->reader, '2036-09-01 03:00:00'),
        'jauh lebih lama' => ($this->visitBy)($this->reader, '2030-01-01 03:00:00'),
    };
    ($this->open)($this->reader, $theirs)->assertOk();
})->with(['belum selesai', 'sudah selesai', 'cabang lain', 'lebih baru', 'jauh lebih lama']);

it('D-191 (c): setiap pembukaan kunjungan dokter lain dicatat satu baris, tanpa dedup', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    ($this->open)($this->reader, $theirs)->assertOk();
    expect(($this->logs)())->toHaveCount(1);
    ($this->open)($this->reader, $theirs)->assertOk();
    ($this->open)($this->reader, $theirs)->assertOk();
    expect(($this->logs)())->toHaveCount(3);
});

it('ACCESS-12, 04-security-privacy.md §Audit, D-191 (c): bentuk log tepat, tanpa isi klinis', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    MedicalRecord::factory()->create(['visit_id' => $theirs->id, 'diagnosis' => 'Diagnosis dokter lain', 'summary' => 'Ringkasan dokter lain']);
    ($this->open)($this->reader, $theirs)->assertOk();

    $log = Activity::query()->sole();
    expect($log->log_name)->toBe('medical-records')->and($log->description)->toBe('view_cross_doctor_history')
        ->and($log->causer_id)->toBe($this->reader->id)->and($log->causer->is($this->reader))->toBeTrue()
        ->and($log->subject->is($theirs))->toBeTrue()
        ->and($log->properties->toArray())->toEqual(['patient_id' => $this->patient->id, 'doctor_ids' => [$this->otherDoctor->id], 'sources' => ['visit']]);
    expect(json_encode($log->properties->toArray()))->not->toContain('Diagnosis dokter lain')->not->toContain('Ringkasan dokter lain');
});

it('D-191 (c): kondisi terakhir odontogram dari dokter lain tercatat sebagai sumber odontogram_latest pada kunjungan sendiri', function () {
    $mine = ($this->visitBy)($this->reader, '2036-03-01 03:00:00');
    ($this->entry)(($this->visitBy)($this->other, '2036-01-01 03:00:00'), 11);
    ($this->entry)(($this->visitBy)($this->reader, '2036-02-01 03:00:00'), 12);
    ($this->open)($this->reader, $mine)->assertOk();

    $log = Activity::query()->sole();
    expect($log->subject->is($mine))->toBeTrue()
        ->and($log->properties->toArray())->toEqual(['patient_id' => $this->patient->id, 'doctor_ids' => [$this->otherDoctor->id], 'sources' => ['odontogram_latest']]);
});

it('D-191 (c): kunjungan dokter lain plus kondisi terakhir dokter berbeda mencatat kedua sumber dan doctor_ids menaik tanpa ganda', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-03-01 03:00:00');
    ($this->entry)(($this->visitBy)($this->other, '2036-01-15 03:00:00'), 11);
    ($this->entry)(($this->visitBy)($this->third, '2036-02-01 03:00:00', $this->branchTwo), 12);
    ($this->entry)(($this->visitBy)($this->reader, '2036-02-15 03:00:00'), 13);
    ($this->open)($this->reader, $theirs)->assertOk();

    $ids = collect([$this->otherDoctor->id, $this->thirdDoctor->id])->sort()->values()->all();
    expect(Activity::query()->sole()->properties->toArray())
        ->toEqual(['patient_id' => $this->patient->id, 'doctor_ids' => $ids, 'sources' => ['visit', 'odontogram_latest']]);
});

it('D-191 (c): entri dokter lain yang sudah diganti, lebih baru dari kunjungan, atau kalah dari entri lebih baru milik pembaca tidak memicu log', function () {
    $mine = ($this->visitBy)($this->reader, '2036-03-01 03:00:00');
    $othersVisit = ($this->visitBy)($this->other, '2036-01-01 03:00:00');
    ($this->entry)($othersVisit, 11, ['superseded_at' => '2036-01-02 03:00:00']);
    ($this->entry)(($this->visitBy)($this->other, '2036-05-01 03:00:00'), 12);
    ($this->entry)($othersVisit, 13);
    ($this->entry)(($this->visitBy)($this->reader, '2036-02-01 03:00:00'), 13);
    ($this->open)($this->reader, $mine)->assertOk();
    expect(($this->logs)())->toHaveCount(0);
});

it('D-191 (c): tidak dicatat untuk kunjungan sendiri tanpa data lintas dokter walau riwayat dokter lain ada', function () {
    $mine = ($this->visitBy)($this->reader, '2036-03-01 03:00:00');
    ($this->visitBy)($this->other, '2036-01-01 03:00:00');
    ($this->entry)($mine, 11);
    ($this->open)($this->reader, $mine)->assertOk()->assertInertia(fn (Assert $page) => $page->has('history', 1));
    expect(($this->logs)())->toHaveCount(0);
});

it('ACCESS-12, D-191 (c): gagal menulis log menggagalkan permintaan, halaman tidak dirender', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    MedicalRecord::factory()->create(['visit_id' => $theirs->id, 'diagnosis' => 'Diagnosis dokter lain']);
    $this->withoutExceptionHandling();
    Activity::creating(fn () => throw new RuntimeException('log gagal'));
    try {
        expect(fn () => ($this->open)($this->reader, $theirs))->toThrow(RuntimeException::class, 'log gagal');
    } finally {
        Activity::flushEventListeners();
    }
    expect(($this->logs)())->toHaveCount(0);
});

it('ACCESS-12, D-191 (c): 403 dan 404 tidak mencatat log', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');
    ($this->open)($superadmin, $theirs)->assertForbidden();
    ($this->open)($this->third, $theirs)->assertNotFound();
    $this->actingAs($this->reader)->get('/staff/visits/'.($theirs->id + 1000))->assertNotFound();
    $this->actingAs($this->reader);
    Role::findByName('doctor')->revokePermissionTo('medical-records.view');
    app()->make(PermissionRegistrar::class)->forgetCachedPermissions();
    ($this->open)($this->reader, $theirs)->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
});

it('ACCESS-12, D-165: dokter yang membaca kunjungan dokter lain tidak bisa mengubahnya dan perubahan tidak dicatat', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    $record = MedicalRecord::factory()->create(['visit_id' => $theirs->id, 'diagnosis' => 'Diagnosis dokter lain']);
    $before = $record->refresh()->getRawOriginal();
    $v = '/staff/visits/'.$theirs->id;
    $this->actingAs($this->reader);
    foreach ([
        ['PATCH', $v.'/medical-record', ['diagnosis' => 'Dicoba ubah']],
        ['PUT', $v.'/odontogram', ['entries' => []]],
        ['PUT', $v.'/medical-record/visibility', ['field' => 'diagnosis', 'is_visible_to_patient' => true]],
        ['POST', $v.'/follow-ups', ['note' => 'Dicoba']],
        ['POST', $v.'/files', ['files' => []]],
    ] as [$method, $url, $body]) {
        $this->json($method, $url, $body)->assertNotFound();
    }
    expect($record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('follow_ups', 0);
    $this->assertDatabaseCount('media', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-191 (d)3, D-186: lampiran kunjungan dokter lain tetap tidak dikirim; tindak lanjutnya terbaca hanya-baca (D-189)', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    $theirs->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName('Lampiran dokter lain')->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $this->other->id, 'visible_to_patient' => true])->toMediaCollection('medical_files');
    $followUp = FollowUp::factory()->create(['visit_id' => $theirs->id, 'created_by_user_id' => $this->other->id, 'note' => 'Kontrol dokter lain']);

    ($this->open)($this->reader, $theirs)->assertOk()->assertDontSee('Lampiran dokter lain')->assertInertia(fn (Assert $page) => $page
        ->where('files', [])->where('can_manage_files', false)->where('can_update_follow_ups', false)
        ->where('follow_ups', [[
            'id' => $followUp->id, 'due_on' => null, 'note' => 'Kontrol dokter lain', 'status' => 'scheduled', 'status_label' => 'Terjadwal', 'can_update' => false, 'version' => 1,
        ]]));
});

it('MED-11, D-191 (e): history berisi kunjungan lain pasien oleh dokter lain dari pembaca, terbaru dulu, hanya lima key', function () {
    $mine = ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    ($this->visitBy)($this->reader, '2036-01-20 03:00:00');
    $first = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    $second = ($this->visitBy)($this->third, '2036-02-01 03:00:00', $this->branchTwo);
    $latest = ($this->visitBy)($this->other, '2036-04-01 03:00:00');
    ($this->visitBy)($this->other, '2036-03-01 03:00:00', null, Patient::factory()->create());

    $expected = [
        ($this->row)($latest, 'drg. Budi', 'Cabang Utama', 'Asia/Jakarta'),
        ($this->row)($second, 'drg. Cici', 'Cabang Kedua', 'Asia/Makassar'),
        ($this->row)($first, 'drg. Budi', 'Cabang Utama', 'Asia/Jakarta'),
    ];
    $history = ($this->open)($this->reader, $mine)->assertOk()->inertiaProps()['history'];
    expect($history)->toBe($expected)->and(array_keys($history[0]))->toBe(HISTORY_ROW_KEYS);
    expect(($this->logs)())->toHaveCount(0);
});

it('MED-11, D-191 (e): history di kunjungan dokter lain tidak memuat kunjungan itu sendiri maupun kunjungan pembaca', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    $third = ($this->visitBy)($this->third, '2036-03-01 03:00:00');
    $history = ($this->open)($this->reader, $theirs)->assertOk()->inertiaProps()['history'];
    expect($history)->toBe([($this->row)($third, 'drg. Cici', 'Cabang Utama', 'Asia/Jakarta')]);
});

it('MED-11, D-191 (e): history tidak memuat isi klinis, ID dokter, ID pasien, atau No. RM', function () {
    $mine = ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    MedicalRecord::factory()->create(['visit_id' => $theirs->id, 'diagnosis' => 'Diagnosis dokter lain']);
    $json = json_encode(($this->open)($this->reader, $mine)->assertOk()->inertiaProps()['history']);
    expect($json)->not->toContain('Diagnosis dokter lain')->not->toContain('doctor_id')->not->toContain('patient_id')
        ->not->toContain($this->patient->medical_record_number);
});

it('ACCESS-12, domains/06-clinical-records/backend.md §4.1: asisten tetap hanya dalam scope praktiknya: tanpa lintas dokter, history kosong, tanpa log', function () {
    $assistant = User::factory()->assistantOf($this->readerDoctor, $this->branch)->withCurrentConsent()->create();
    $mine = ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $theirs = ($this->visitBy)($this->other, '2036-02-01 03:00:00');
    ($this->entry)($theirs, 11);
    MedicalRecord::factory()->create(['visit_id' => $theirs->id, 'diagnosis' => 'Diagnosis dokter lain']);

    ($this->open)($assistant, $theirs)->assertNotFound()->assertDontSee('Diagnosis dokter lain');
    ($this->open)($assistant, $mine)->assertOk()->assertInertia(fn (Assert $page) => $page->where('history', [])->where('odontogram.latest', []));
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-11, D-191 (e): staff/patients/show mengirim visits dalam scope baca klinis petugas tanpa lintas dokter, dengan baris yang sama', function () {
    DoctorBranch::factory()->create(['doctor_id' => $this->readerDoctor->id, 'branch_id' => $this->branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->readerDoctor->id, 'branch_id' => $this->branch->id]);
    Appointment::factory()->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $session->id]);
    $assistant = User::factory()->assistantOf($this->readerDoctor, $this->branch)->withCurrentConsent()->create();
    $older = ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $newer = ($this->visitBy)($this->reader, '2036-02-01 03:00:00');
    $otherBranch = ($this->visitBy)($this->reader, '2036-03-01 03:00:00', $this->branchTwo);
    ($this->visitBy)($this->other, '2036-04-01 03:00:00');
    ($this->visitBy)($this->reader, '2036-05-01 03:00:00', null, Patient::factory()->create());
    $url = route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'visits']);

    $doctorRows = $this->actingAs($this->reader)->get($url)->assertOk()->inertiaProps()['visits']['data'];
    expect($doctorRows)->toBe([
        ($this->row)($otherBranch, 'drg. Rina', 'Cabang Kedua', 'Asia/Makassar'),
        ($this->row)($newer, 'drg. Rina', 'Cabang Utama', 'Asia/Jakarta'),
        ($this->row)($older, 'drg. Rina', 'Cabang Utama', 'Asia/Jakarta'),
    ])->and(array_keys($doctorRows[0]))->toBe(HISTORY_ROW_KEYS);

    $this->actingAs($assistant)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('visits.data', [
        ($this->row)($newer, 'drg. Rina', 'Cabang Utama', 'Asia/Jakarta'),
        ($this->row)($older, 'drg. Rina', 'Cabang Utama', 'Asia/Jakarta'),
    ]));
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-11, D-191 (e): staff/patients/show tanpa hak baca klinis mengirim visits kosong', function () {
    ($this->visitBy)($this->reader, '2036-01-01 03:00:00');
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view'); // tanpa hak baca klinis
    $this->actingAs($superadmin)->get(route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'visits']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('visits', null));
});

it('TC-51, D-191 (c): query halaman kunjungan tidak bertambah menurut jumlah kunjungan dokter lain', function () {
    $mine = ($this->visitBy)($this->reader, '2036-12-01 03:00:00');
    $count = function () use ($mine): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->reader)->get('/staff/visits/'.$mine->id)->assertOk();
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    };
    ($this->entry)(($this->visitBy)($this->other, '2036-01-01 03:00:00'), 11);
    $count();
    $small = $count();
    foreach (range(2, 8) as $month) {
        $visit = ($this->visitBy)($this->other, '2036-0'.$month.'-01 03:00:00');
        ($this->entry)($visit, 10 + $month);
    }
    expect($count())->toBe($small);
});
