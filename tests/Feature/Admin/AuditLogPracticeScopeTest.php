<?php

use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Riwayat perubahan untuk dokter dan asisten (MT-T11.8-01). Harapan dari D-250 (bukan dari kode), D-238 butir 2, D-218 K1/K6,
| D-244 butir 6 + P4 + P7: dokter melihat catatan operasional praktiknya sendiri + `medical-*` pasien/kunjungan yang ia tangani;
| asisten melihat catatan operasional praktik dokter yang ia bantu (assignment Active saat dibuka), tidak pernah `medical-*`;
| jenis di luar daftar tidak tampil; akun ganda = gabungan; Superadmin, Admin cabang, Admin tanpa cabang, dan pemegang izin
| non-Admin tanpa role tidak berubah; pasien tetap 403.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 03:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->alpha = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $this->beta = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);

    // Dokter A praktik di Alpha dan Beta; dokter B di Alpha (cabang sama dengan A); dokter C hanya di Beta.
    [$this->docA, $this->docB, $this->docC] = array_map(
        fn () => Doctor::factory()->create(['user_id' => User::factory()->withCurrentConsent()->create()->id]),
        [1, 2, 3],
    );
    foreach ([[$this->docA, $this->alpha], [$this->docA, $this->beta], [$this->docB, $this->alpha], [$this->docC, $this->beta]] as [$doctor, $branch]) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    }
    $this->userA = $this->docA->user;
    $this->userB = $this->docB->user;
    $this->userC = $this->docC->user;

    // Asisten: aktif untuk dokter A di Alpha; satu menunggu dan satu dicabut untuk dokter A di Alpha.
    $this->assistant = User::factory()->withCurrentConsent()->assistantOf($this->docA, $this->alpha)->create();
    $this->assistantPending = User::factory()->withCurrentConsent()->create();
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->docA->id, 'assistant_user_id' => $this->assistantPending->id, 'branch_id' => $this->alpha->id, 'status' => AssignmentStatus::PendingConfiguration]);
    $this->assistantRevoked = User::factory()->withCurrentConsent()->create();
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->docA->id, 'assistant_user_id' => $this->assistantRevoked->id, 'branch_id' => $this->alpha->id, 'status' => AssignmentStatus::Revoked, 'revoked_at' => now()]);

    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actor = User::factory()->create()->assignRole('superadmin');
});

function scopeLog(string $logName, string $description, array $properties = [], ?Model $subject = null): int
{
    $logger = activity($logName)->causedBy(test()->actor)->withProperties($properties);
    if ($subject !== null) {
        $logger->performedOn($subject);
    }
    $logger->log($description);

    return (int) Activity::query()->latest('id')->value('id');
}

/** Halaman yang ditutup (alihan penyiapan/asisten dicabut) dianggap tanpa catatan. @return list<int> */
function scopeIdsOrBlocked(User $viewer): array
{
    $response = test()->actingAs($viewer)->get('/admin/audit-log');

    return $response->status() === 200 ? collect($response->inertiaProps('logs.data'))->pluck('id')->map(fn ($id): int => (int) $id)->all() : [];
}

/** Semua halaman (bawaan 10 per halaman, D-286). @return list<int> */
function scopeIds(User $viewer, string $query = ''): array
{
    $ids = [];
    $page = 1;
    do {
        $response = test()->actingAs($viewer)->get('/admin/audit-log'.($query === '' ? '?' : $query.'&').'page='.$page)->assertOk();
        $ids = [...$ids, ...collect($response->inertiaProps('logs.data'))->pluck('id')->map(fn ($id): int => (int) $id)->all()];
        $last = (int) $response->inertiaProps('logs.meta.last_page');
    } while (++$page <= $last);

    return $ids;
}

function scopeSession(Doctor $doctor, Branch $branch): AppointmentSession
{
    static $n = 0;

    return AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => CarbonImmutable::parse('2026-12-01 01:00:00', 'UTC')->addHours(++$n), 'ends_at' => CarbonImmutable::parse('2026-12-01 01:30:00', 'UTC')->addHours($n),
    ]);
}

function scopeVisit(Doctor $doctor, Branch $branch): Visit
{
    $session = scopeSession($doctor, $branch);

    return Visit::factory()->create(['appointment_id' => Appointment::factory()->create(['appointment_session_id' => $session->id])->id]);
}

/**
 * Catatan operasional praktik dokter `$doctor` di `$branch` dari tiap jenis yang termasuk daftar D-250 butir 1.
 *
 * @return array<string, int>
 */
function practiceLogs(Doctor $doctor, Branch $branch): array
{
    $session = scopeSession($doctor, $branch);
    $scope = ['doctor_id' => $doctor->id, 'branch_id' => $branch->id];

    return [
        'jadwal rutin' => scopeLog('schedules', 'update_practice_schedule', $scope),
        'pengecualian jadwal' => scopeLog('schedules', 'create_schedule_exception', $scope),
        'sesi' => scopeLog('schedules', 'update_session', $scope, $session),
        'pendaftaran' => scopeLog('appointments', 'cancel_appointment', ['appointment_session_id' => $session->id, 'cancellation_reason' => 'x']),
        'toleransi' => scopeLog('doctor-settings', 'update_late_tolerance', ['doctor_id' => $doctor->id, 'before' => ['late_after_minutes' => 5], 'after' => ['late_after_minutes' => 9]], $doctor),
        'status praktik cabang' => scopeLog('access', 'update_doctor_branch_status', ['scope' => $scope, 'before' => ['is_active' => true], 'after' => ['is_active' => false]], $doctor->user),
        'undangan asisten' => scopeLog('access', 'create_assistant_invite', ['scope' => [...$scope, 'invite_id' => 1, 'assignment_id' => null]]),
        'penugasan asisten' => scopeLog('access', 'revoke_assignment', ['scope' => [...$scope, 'assignment_id' => 1]]),
        'delegasi edit' => scopeLog('medical-edit-rights', 'grant_medical_edit_delegation', ['scope' => [...$scope, 'delegation_id' => 1]]),
    ];
}

/**
 * Catatan klinis `medical-*` untuk kunjungan `$doctor` di `$branch`, dengan isi klinis rahasia untuk uji penyaringan.
 *
 * @return array<string, int>
 */
function medicalLogs(Doctor $doctor, Branch $branch): array
{
    $visit = scopeVisit($doctor, $branch);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id]);

    return [
        'ubah rekam' => scopeLog('medical-records', 'save_medical_record', ['old' => ['diagnosis' => 'RAHASIA-LAMA'], 'new' => ['diagnosis' => 'RAHASIA-BARU'], 'version' => 2, 'method' => 'direct'], $record),
        'odontogram' => scopeLog('medical-records', 'save_odontogram', ['method' => 'direct'], $visit),
        'cetak' => scopeLog('medical-records', 'print_visit_summary', ['patient_id' => $visit->patient_id], $visit),
        'unggah berkas' => scopeLog('medical-files', 'upload_medical_file', ['visit_id' => $visit->id, 'name' => 'RAHASIA-berkas.jpg', 'size' => 10, 'mime_type' => 'image/jpeg']),
        'unduh berkas' => scopeLog('medical-files', 'download_medical_file', ['visit_id' => $visit->id, 'name' => 'RAHASIA-berkas.jpg', 'size' => 10, 'mime_type' => 'image/jpeg']),
    ];
}

/** @return list<int> catatan di luar daftar D-250 yang tidak boleh tampil bagi dokter/asisten */
function outOfListLogs(User $other): array
{
    return [
        scopeLog('auth', 'login', ['user_id' => $other->id, 'result' => 'success']),
        scopeLog('auth', 'issue_manual_password_reset', ['user_id' => $other->id, 'result' => 'issued'], $other),
        scopeLog('system-settings', 'update_system_setting', ['key' => 'x']),
        scopeLog('whatsapp', 'reset_whatsapp_pairing', ['result' => 'ok']),
        scopeLog('reports', 'export_operational_report', ['format' => 'csv']),
        scopeLog('patients', 'update_patient_identity', ['reason' => 'x']),
        scopeLog('tooth-conditions', 'update_tooth_condition', ['code' => 'X']),
        scopeLog('consents', 'publish_consent_text', ['consent_type' => 'privacy_notice']),
        scopeLog('treatments', 'update_treatment', ['branch_id' => test()->alpha->id]),
        scopeLog('access', 'update_user_access', ['scope' => ['assignment_ids' => []]], $other),
        scopeLog('access', 'update_account_status', ['scope' => ['assignment_ids' => []]], $other),
        scopeLog('branches', 'update_branch', ['branch_id' => test()->alpha->id], test()->alpha),
    ];
}

// ---------------------------------------------------------------- gerbang

it('D-250 (3): dokter dan asisten kini boleh membuka halaman; pasien tetap 403; prop lingkup menyebut jenisnya', function () {
    $this->actingAs($this->userA)->get('/admin/audit-log')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/audit-log')->where('scope', 'practice')->where('practice_roles', ['doctor'])->where('can_view_medical_logs', true));
    $this->actingAs($this->assistant)->get('/admin/audit-log')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scope', 'practice')->where('practice_roles', ['assistant'])->where('can_view_medical_logs', false));
    $this->actingAs($this->superadmin)->get('/admin/audit-log')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scope', 'all')->where('practice_roles', [])->where('can_view_medical_logs', true));

    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->get('/admin/audit-log')->assertForbidden();
});

// ---------------------------------------------------------------- dokter

it('D-250 (1): dokter A melihat semua jenis catatan operasional praktiknya, di semua cabang praktiknya', function () {
    $mine = [...array_values(practiceLogs($this->docA, $this->alpha)), ...array_values(practiceLogs($this->docA, $this->beta))];

    expect(scopeIds($this->userA))->toEqualCanonicalizing(array_values($mine));
});

it('D-250 (1): dokter A tidak melihat praktik dokter B (cabang sama) maupun dokter C (cabang lain)', function () {
    $mine = practiceLogs($this->docA, $this->alpha);
    practiceLogs($this->docB, $this->alpha);
    practiceLogs($this->docC, $this->beta);

    expect(scopeIds($this->userA))->toEqualCanonicalizing(array_values($mine));
});

it('D-250 (1): jenis log di luar daftar tidak tampil bagi dokter walau menyangkut akunnya sendiri', function () {
    $mine = practiceLogs($this->docA, $this->alpha);
    $outside = [...outOfListLogs($this->userA), ...outOfListLogs($this->userB)];

    $seen = scopeIds($this->userA);
    expect($seen)->toEqualCanonicalizing(array_values($mine));
    foreach ($outside as $id) {
        expect($seen)->not->toContain($id);
    }
});

it('D-250 (2): dokter A melihat medical-* kunjungan yang ia tangani dan tidak milik dokter lain; nilai klinis tidak pernah tampil', function () {
    $mine = medicalLogs($this->docA, $this->alpha);
    medicalLogs($this->docB, $this->alpha);
    medicalLogs($this->docC, $this->beta);

    $this->actingAs($this->userA)->get('/admin/audit-log')->assertOk()->assertInertia(function (Assert $page) use ($mine) {
        $logs = collect($page->toArray()['props']['logs']['data']);
        expect($logs->pluck('id')->all())->toEqualCanonicalizing(array_values($mine));
        expect($logs->every(fn (array $log): bool => in_array($log['log_name'], ['medical-records', 'medical-files'], true) && $log['detail']['restricted'] === true))->toBeTrue();
        expect(json_encode($page->toArray()['props']))->not->toContain('RAHASIA');
    });
});

it('D-250 (2): dokter melihat siapa membaca riwayat lintas dokter miliknya (doctor_ids memuat dirinya), bukan milik dokter lain', function () {
    $visitB = scopeVisit($this->docB, $this->alpha);
    $read = scopeLog('medical-records', 'view_cross_doctor_history', ['patient_id' => $visitB->patient_id, 'doctor_ids' => [$this->docA->id, $this->docB->id], 'sources' => ['visit']], $visitB);
    $unrelated = scopeLog('medical-records', 'view_cross_doctor_history', ['patient_id' => 99, 'doctor_ids' => [$this->docC->id], 'sources' => ['visit']], $visitB);

    expect(scopeIds($this->userA))->toContain($read)->not->toContain($unrelated);
    expect(scopeIds($this->userC))->toContain($unrelated)->not->toContain($read);
});

it('D-250 (1): filter jenis log dokter hanya menawarkan jenis yang boleh dilihat; log_name di luar lingkup ditolak (422)', function () {
    $this->actingAs($this->userA)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('options.log_names', fn ($names) => collect($names)->pluck('value')->sort()->values()->all() === ['access', 'appointments', 'doctor-settings', 'medical-edit-rights', 'medical-files', 'medical-records', 'schedules']));

    foreach (['auth', 'system-settings', 'whatsapp', 'reports', 'patients', 'branches', 'consents', 'tooth-conditions', 'treatments'] as $logName) {
        $this->actingAs($this->userA)->get('/admin/audit-log?log_name='.$logName)->assertSessionHasErrors('log_name');
    }
});

it('D-250: filter log_name, pelaku, dan tanggal tetap bekerja di dalam lingkup dokter', function () {
    $mine = practiceLogs($this->docA, $this->alpha);
    $medical = medicalLogs($this->docA, $this->alpha);
    Activity::query()->whereKey($mine['jadwal rutin'])->update(['created_at' => '2026-11-10 03:00:00']);
    practiceLogs($this->docB, $this->alpha);

    expect(scopeIds($this->userA, '?log_name=schedules'))->toEqualCanonicalizing([$mine['jadwal rutin'], $mine['pengecualian jadwal'], $mine['sesi']]);
    expect(scopeIds($this->userA, '?log_name=medical-files'))->toEqualCanonicalizing([$medical['unggah berkas'], $medical['unduh berkas']]);
    expect(scopeIds($this->userA, '?date_from=2026-11-10&date_to=2026-11-10'))->toBe([$mine['jadwal rutin']]);
    expect(scopeIds($this->userA, '?causer='.urlencode($this->actor->name)))->toHaveCount(count($mine) + count($medical));
    expect(scopeIds($this->userA, '?causer=tidak-ada-nama-ini'))->toBe([]);
});

// ---------------------------------------------------------------- asisten

it('D-250 (1): asisten Active melihat catatan operasional praktik dokter yang ia bantu di cabang penugasannya, bukan dokter/cabang lain', function () {
    $mine = practiceLogs($this->docA, $this->alpha);
    $otherBranch = practiceLogs($this->docA, $this->beta); // dokter yang sama, cabang yang tidak ia bantu
    practiceLogs($this->docB, $this->alpha);
    practiceLogs($this->docC, $this->beta);

    // Toleransi keterlambatan berlaku di semua cabang dokter (cabang NULL): terlihat oleh asisten yang punya assignment Active dengan dokter itu.
    expect(scopeIds($this->assistant))->toEqualCanonicalizing([...array_values($mine), $otherBranch['toleransi']]);
});

it('D-250 (2): asisten tidak pernah melihat medical-*, juga untuk kunjungan dokter yang ia bantu', function () {
    $mine = practiceLogs($this->docA, $this->alpha);
    $medical = medicalLogs($this->docA, $this->alpha);

    $seen = scopeIds($this->assistant);
    expect($seen)->toEqualCanonicalizing(array_values($mine));
    foreach ($medical as $id) {
        expect($seen)->not->toContain($id);
    }
    $this->actingAs($this->assistant)->get('/admin/audit-log?log_name=medical-records')->assertSessionHasErrors('log_name');
    $this->actingAs($this->assistant)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page
        ->where('options.log_names', fn ($names) => collect($names)->pluck('value')->sort()->values()->all() === ['access', 'appointments', 'doctor-settings', 'medical-edit-rights', 'schedules']));
});

it('D-250 (1): assignment Pending atau Revoked tidak memberi lingkup apa pun', function () {
    practiceLogs($this->docA, $this->alpha);

    // Asisten Pending dialihkan ke penyiapan sebelum halaman; apa pun yang terjadi, tidak ada catatan yang terbuka.
    expect(scopeIdsOrBlocked($this->assistantPending))->toBe([])->and(scopeIdsOrBlocked($this->assistantRevoked))->toBe([]);
});

it('D-250 (1): setelah assignment dicabut, catatan praktik itu hilang dari lingkup asisten (dibaca saat halaman dibuka)', function () {
    $mine = practiceLogs($this->docA, $this->alpha);
    expect(scopeIds($this->assistant))->toEqualCanonicalizing(array_values($mine));

    DoctorAssistantAssignment::query()->where('assistant_user_id', $this->assistant->id)->update(['status' => AssignmentStatus::Revoked, 'revoked_at' => now()]);

    expect(scopeIdsOrBlocked($this->assistant))->toBe([]);
});

it('D-250 (1): jenis log di luar daftar tidak tampil bagi asisten', function () {
    $mine = practiceLogs($this->docA, $this->alpha);
    $outside = outOfListLogs($this->assistant);

    $seen = scopeIds($this->assistant);
    expect($seen)->toEqualCanonicalizing(array_values($mine));
    foreach ($outside as $id) {
        expect($seen)->not->toContain($id);
    }
});

// ---------------------------------------------------------------- akun ganda

it('D-250 (3): Admin Alpha + dokter A melihat gabungan; medical-* hanya dari lingkup dokternya', function () {
    $dual = $this->userA;
    $dual->assignRole('admin');
    $dual->adminBranches()->attach($this->alpha->id);
    $aMine = practiceLogs($this->docA, $this->beta);        // lingkup dokter (cabang yang tidak ia pegang sebagai Admin)
    $alphaOther = practiceLogs($this->docB, $this->alpha);  // lingkup Admin Alpha
    $betaOther = practiceLogs($this->docC, $this->beta);    // di luar keduanya
    $aMedical = medicalLogs($this->docA, $this->beta);
    $bMedical = medicalLogs($this->docB, $this->alpha);     // cabang Admin, tetapi bukan pasien dokter ini

    $this->actingAs($dual)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page->where('scope', 'branches_practice')->where('practice_roles', ['doctor'])->where('can_view_medical_logs', true));
    $seen = scopeIds($dual);
    expect($seen)->toContain(...array_values($aMine))->toContain(...array_values($alphaOther))->toContain(...array_values($aMedical));
    foreach (array_merge(array_values($betaOther), array_values($bMedical)) as $id) {
        expect($seen)->not->toContain($id);
    }
});

it('D-250 (3): dokter A + asisten dokter C melihat gabungan; medical-* hanya milik dokter A', function () {
    $dual = $this->userA;
    $dual->assignRole('assistant');
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->docC->id, 'assistant_user_id' => $dual->id, 'branch_id' => $this->beta->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    $own = practiceLogs($this->docA, $this->alpha);
    $helped = practiceLogs($this->docC, $this->beta);
    $other = practiceLogs($this->docB, $this->alpha);
    $ownMedical = medicalLogs($this->docA, $this->alpha);
    $helpedMedical = medicalLogs($this->docC, $this->beta);

    $this->actingAs($dual)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page->where('scope', 'practice')->where('practice_roles', ['doctor', 'assistant']));
    $seen = scopeIds($dual);
    expect($seen)->toContain(...array_values($own))->toContain(...array_values($helped))->toContain(...array_values($ownMedical));
    foreach (array_merge(array_values($other), array_values($helpedMedical)) as $id) {
        expect($seen)->not->toContain($id);
    }
});

// ---------------------------------------------------------------- regresi

it('D-250, D-244 P4, D-439, D-555, D-581: Superadmin tetap global; pemegang izin tanpa role 403 dan lingkupnya kosong; Admin tanpa cabang tetap 403', function () {
    $all = [...array_values(practiceLogs($this->docA, $this->alpha)), ...array_values(practiceLogs($this->docC, $this->beta)), ...array_values(medicalLogs($this->docB, $this->alpha)), ...outOfListLogs($this->userA)];
    $holder = User::factory()->withCurrentConsent()->create();
    $holder->givePermissionTo('audit-log.view');
    $adminNone = User::factory()->withCurrentConsent()->adminOf()->create();

    expect(scopeIds($this->superadmin))->toEqualCanonicalizing(array_values($all));
    expect(scopeIdsOrBlocked($holder))->toBe([]);
    $this->actingAs($holder)->get('/admin/audit-log')->assertForbidden();
    $this->actingAs($adminNone)->get('/admin/audit-log')->assertForbidden();
});

it('D-250, D-244 P7: Admin cabang tetap melihat catatan cabangnya saja (tanpa medical-*) dan prop scope=branches', function () {
    $admin = User::factory()->withCurrentConsent()->adminOf($this->alpha)->create();
    $alpha = practiceLogs($this->docB, $this->alpha);
    practiceLogs($this->docC, $this->beta);
    medicalLogs($this->docB, $this->alpha);

    expect(scopeIds($admin))->toEqualCanonicalizing(array_values($alpha));
    $this->actingAs($admin)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page->where('scope', 'branches')->where('practice_roles', [])->where('can_view_medical_logs', false));
});

it('D-250: lingkup ditentukan role, bukan izin langsung: asisten dengan izin langsung tidak menjadi global', function () {
    $mine = practiceLogs($this->docA, $this->alpha);
    practiceLogs($this->docC, $this->beta);
    $this->assistant->givePermissionTo(['audit-log.view', 'medical-records.view']);

    expect(scopeIds($this->assistant))->toEqualCanonicalizing(array_values($mine));
});

// ---------------------------------------------------------------- performa

it('D-218, D-250: jumlah query halaman dokter dan asisten tetap saat catatan bertambah (tanpa query per baris)', function () {
    $count = function (User $viewer): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($viewer)->get('/admin/audit-log')->assertOk();
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    };
    practiceLogs($this->docA, $this->alpha);
    $count($this->userA);
    $count($this->assistant);
    $fewDoctor = $count($this->userA);
    $fewAssistant = $count($this->assistant);
    foreach (range(1, 3) as $i) {
        practiceLogs($this->docA, $this->alpha);
        medicalLogs($this->docA, $this->alpha);
    }

    expect($count($this->userA))->toBe($fewDoctor)->and($count($this->assistant))->toBe($fewAssistant);
});

it('MT-T11.8-02, D-250: prop sementara scoped_to_branches sudah dihapus dari server; lingkup hanya lewat scope dan practice_roles', function () {
    foreach ([$this->userA, $this->assistant, $this->superadmin, User::factory()->withCurrentConsent()->adminOf($this->alpha)->create()] as $viewer) {
        $this->actingAs($viewer)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page->has('scope')->has('practice_roles')->has('can_view_medical_logs')->missing('scoped_to_branches'));
    }
});
