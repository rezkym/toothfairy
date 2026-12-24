<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Admin cabang di halaman audit log (MT-T10.4-04). Harapan dari D-242 butir 3d, D-244 butir 5 + P7 + P4, rancangan disetujui:
| Admin hanya melihat catatan berkaitan dengan cabangnya (baris `activity_log_branches`), hanya jenis P7 (access, schedules,
| appointments, doctor-settings, branches + auth issue_manual_password_reset/create_temporary_account), tidak pernah medical-*;
| catatan tanpa cabang tidak tampil; daftar cabang di detail disaring ke cabang pemirsa; Superadmin dan pemegang non-Admin
| tidak berubah; Admin tanpa cabang 403.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 03:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $this->b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->a)->create();
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actor = User::factory()->create()->assignRole('superadmin');
});

/** @return list<int> */
function viewerLogIds(User $viewer, string $query = ''): array
{
    return collect(test()->actingAs($viewer)->get('/admin/audit-log'.$query)->assertOk()->inertiaProps('logs.data'))->pluck('id')->map(fn ($id): int => (int) $id)->all();
}

function logRow(string $logName, string $description, array $properties = [], ?Model $subject = null): int
{
    $logger = activity($logName)->causedBy(test()->actor)->withProperties($properties);
    if ($subject !== null) {
        $logger->performedOn($subject);
    }
    $logger->log($description);

    return (int) Activity::query()->latest('id')->value('id');
}

// ---------------------------------------------------------------- izin dan gerbang

it('D-244 (2), (5): role admin kini memegang audit-log.view; Admin tanpa cabang tetap 403 oleh gerbang pusat', function () {
    expect($this->adminA->can('audit-log.view'))->toBeTrue();

    $this->actingAs($this->adminA)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/audit-log')->where('scope', 'branches'));
    $this->actingAs($this->adminNone)->get('/admin/audit-log')->assertForbidden();
    $this->actingAs($this->superadmin)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page->where('scope', 'all'));
});

// ---------------------------------------------------------------- lingkup cabang (P7)

it('D-242 (3d), P7: Admin hanya melihat catatan operasional cabangnya; cabang lain dan catatan tanpa cabang tidak tampil', function () {
    $doctorA = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctorA->id, 'branch_id' => $this->a->id]);
    $doctorB = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctorB->id, 'branch_id' => $this->b->id]);
    $sessionA = AppointmentSession::factory()->create(['branch_id' => $this->a->id]);
    $sessionB = AppointmentSession::factory()->create(['branch_id' => $this->b->id]);

    $visible = [
        logRow('branches', 'update_branch', ['branch_id' => $this->a->id, 'before' => ['name' => 'x'], 'after' => ['name' => 'y']], $this->a),
        logRow('access', 'update_doctor_branch_status', ['scope' => ['doctor_id' => $doctorA->id, 'branch_id' => $this->a->id], 'before' => ['is_active' => true], 'after' => ['is_active' => false]], $doctorA->user),
        logRow('schedules', 'create_manual_session', ['branch_id' => $this->a->id, 'doctor_id' => $doctorA->id]),
        logRow('appointments', 'cancel_appointment', ['appointment_session_id' => $sessionA->id, 'cancellation_reason' => 'x'], Appointment::factory()->create(['appointment_session_id' => $sessionA->id])),
        logRow('auth', 'issue_manual_password_reset', ['user_id' => $doctorA->user_id, 'result' => 'issued', 'method' => 'manual_code'], $doctorA->user),
        logRow('doctor-settings', 'update_late_tolerance', ['doctor_id' => $doctorA->id, 'before' => ['late_after_minutes' => 5], 'after' => ['late_after_minutes' => 9]], $doctorA),
    ];
    logRow('branches', 'update_branch', ['branch_id' => $this->b->id], $this->b);
    logRow('access', 'update_doctor_branch_status', ['scope' => ['doctor_id' => $doctorB->id, 'branch_id' => $this->b->id]], $doctorB->user);
    logRow('schedules', 'create_manual_session', ['branch_id' => $this->b->id]);
    logRow('appointments', 'cancel_appointment', ['appointment_session_id' => $sessionB->id], Appointment::factory()->create(['appointment_session_id' => $sessionB->id]));
    logRow('auth', 'issue_manual_password_reset', ['user_id' => $doctorB->user_id], $doctorB->user);
    // Catatan lama tanpa baris penghubung (dibuat langsung): tidak tampil bagi Admin walau jenisnya P7.
    $orphan = Activity::query()->create(['log_name' => 'schedules', 'description' => 'update_session', 'properties' => ['branch_id' => $this->a->id]])->id;

    $ids = viewerLogIds($this->adminA);

    expect($ids)->toEqualCanonicalizing($visible)->and($ids)->not->toContain($orphan);
});

it('D-600: Admin melihat catatan Hak ubah rekam medis hanya untuk cabangnya (seperti aksi delegasi di access dulu); bukan log medis untuk aturan visibilitas', function () {
    $doctor = Doctor::factory()->create();
    $own = logRow('medical-edit-rights', 'grant_medical_edit_delegation', ['scope' => ['doctor_id' => $doctor->id, 'branch_id' => $this->a->id, 'delegation_id' => 1]]);
    $other = logRow('medical-edit-rights', 'revoke_medical_edit_delegation', ['scope' => ['doctor_id' => $doctor->id, 'branch_id' => $this->b->id, 'delegation_id' => 2]]);

    expect(viewerLogIds($this->adminA))->toBe([$own])
        ->and(viewerLogIds($this->adminA, '?log_name=medical-edit-rights'))->toBe([$own])
        ->and(viewerLogIds($this->superadmin))->toEqualCanonicalizing([$own, $other]);
});

it('D-242 (3d), P7: Admin tidak pernah melihat medical-records/medical-files, termasuk bila ada baris penghubung (pertahanan lapis kedua)', function (string $logName, string $description) {
    $medical = logRow($logName, $description, ['branch_id' => $this->a->id]);
    DB::table('activity_log_branches')->insert(['activity_log_id' => $medical, 'branch_id' => $this->a->id]);
    $visible = logRow('schedules', 'update_session', ['branch_id' => $this->a->id]);

    expect(viewerLogIds($this->adminA))->toBe([$visible])
        ->and(viewerLogIds($this->superadmin))->toContain($medical);
})->with([['medical-records', 'save_medical_record'], ['medical-files', 'download_medical_file']]);

it('P7: login, ganti password, dan reset OTP pengguna tidak tampil bagi Admin; aksi auth petugas hanya dua; target pasien oleh Superadmin tidak tampil (Q2, D-251 (6): pelaku Admin/dokter/asisten diuji di AuditLogPatientTargetBranchTest)', function () {
    $doctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->a->id]);
    $patientUser = User::factory()->create()->assignRole('patient');
    foreach (['login', 'change_password', 'reset_password', 'request_password_reset_otp'] as $description) {
        logRow('auth', $description, ['user_id' => $doctor->user_id, 'branch_id' => $this->a->id], $doctor->user);
        DB::table('activity_log_branches')->insert(['activity_log_id' => Activity::query()->latest('id')->value('id'), 'branch_id' => $this->a->id]);
    }
    logRow('auth', 'issue_manual_password_reset', ['user_id' => $patientUser->id], $patientUser);
    $shown = [
        logRow('auth', 'issue_manual_password_reset', ['user_id' => $doctor->user_id], $doctor->user),
        logRow('auth', 'create_temporary_account', ['user_id' => $doctor->user_id, 'method' => 'admin_doctor'], $doctor->user),
    ];

    expect(viewerLogIds($this->adminA))->toEqualCanonicalizing($shown);
});

it('P7: log di luar P7 (patients, reports, system-settings, consents, whatsapp, treatments) tidak tampil bagi Admin walau ada baris penghubung', function () {
    $ids = [];
    foreach ([['patients', 'move_patient_to_account'], ['reports', 'export_operational_report'], ['system-settings', 'update_system_setting'], ['consents', 'publish_consent_text'], ['whatsapp', 'reset_whatsapp_pairing'], ['treatments', 'create_treatment']] as [$name, $description]) {
        $ids[] = logRow($name, $description, ['branch_id' => $this->a->id]);
        DB::table('activity_log_branches')->insert(['activity_log_id' => end($ids), 'branch_id' => $this->a->id]);
    }

    expect(viewerLogIds($this->adminA))->toBe([]);
});

// ---------------------------------------------------------------- multi-cabang dan penyaringan detail (butir 6)

it('D-244 (5)/(6): catatan multi-cabang tampil di tiap cabang terkait dan detail hanya memuat cabang pemirsa', function () {
    $doctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->a->id]);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->b->id]);
    $log = logRow('access', 'update_doctor_branches', [
        'giver_user_id' => $this->actor->id, 'receiver_user_id' => $doctor->user_id, 'scope' => ['doctor_id' => $doctor->id],
        'before' => ['branch_ids' => [$this->a->id, $this->b->id]], 'after' => ['branch_ids' => [$this->b->id]],
    ], $doctor->user);
    $adminB = User::factory()->withCurrentConsent()->adminOf($this->b)->create();

    $a = $this->actingAs($this->adminA)->get('/admin/audit-log')->assertOk()->inertiaProps('logs.data')[0];
    $b = $this->actingAs($adminB)->get('/admin/audit-log')->assertOk()->inertiaProps('logs.data')[0];
    $all = $this->actingAs($this->superadmin)->get('/admin/audit-log')->inertiaProps('logs.data')[0];

    expect($a['id'])->toBe($log)->and($a['detail']['before']['branch_ids'])->toBe([$this->a->id])->and($a['detail']['after']['branch_ids'])->toBe([])
        ->and($b['detail']['before']['branch_ids'])->toBe([$this->b->id])->and($b['detail']['after']['branch_ids'])->toBe([$this->b->id])
        ->and($all['detail']['before']['branch_ids'])->toBe([$this->a->id, $this->b->id]);
});

it('Q3, D-244 (6): catatan hak akses akun Admin lain di cabang yang sama tampil, tanpa nama atau id cabang lain', function () {
    $other = User::factory()->adminOf($this->a, $this->b)->create();
    $log = logRow('access', 'update_user_access', [
        'giver_user_id' => $this->actor->id, 'receiver_user_id' => $other->id, 'scope' => ['assignment_ids' => []],
        'before' => ['roles' => ['admin'], 'permissions' => [], 'branches' => [['id' => $this->a->id, 'name' => 'Cabang Alpha']]],
        'after' => ['roles' => ['admin'], 'permissions' => [], 'branches' => [['id' => $this->a->id, 'name' => 'Cabang Alpha'], ['id' => $this->b->id, 'name' => 'Cabang Beta']]],
    ], $other);

    $response = $this->actingAs($this->adminA)->get('/admin/audit-log')->assertOk();
    $row = $response->inertiaProps('logs.data')[0];

    expect($row['id'])->toBe($log)->and($row['detail']['after']['branches'])->toBe([['id' => $this->a->id, 'name' => 'Cabang Alpha']])
        ->and($response->getContent())->not->toContain('Cabang Beta');
});

// ---------------------------------------------------------------- filter jenis log

it('P7, D-439, D-555, D-581: opsi filter jenis log Admin hanya jenis P7 tanpa medical-*; Superadmin kini 16 jenis (D-600, D-1001); pemegang non-Admin 403', function () {
    $holder = User::factory()->withCurrentConsent()->create()->givePermissionTo('audit-log.view');

    $admin = collect($this->actingAs($this->adminA)->get('/admin/audit-log')->inertiaProps('options')['log_names'])->pluck('value')->all();

    expect($admin)->toEqualCanonicalizing(['access', 'medical-edit-rights', 'schedules', 'appointments', 'doctor-settings', 'branches', 'auth'])
        ->and(collect($this->actingAs($this->superadmin)->get('/admin/audit-log')->inertiaProps('options')['log_names']))->toHaveCount(16)
        ->and($this->actingAs($holder)->get('/admin/audit-log')->status())->toBe(403);
});

it('P7: Admin yang memfilter log_name di luar P7 (medical-records, patients) ditolak 422; filter P7 bekerja', function () {
    $this->actingAs($this->adminA)->getJson('/admin/audit-log?log_name=medical-records')->assertUnprocessable()->assertJsonValidationErrors('log_name');
    $this->actingAs($this->adminA)->getJson('/admin/audit-log?log_name=patients')->assertUnprocessable();
    $session = logRow('schedules', 'update_session', ['branch_id' => $this->a->id]);
    logRow('branches', 'update_branch', ['branch_id' => $this->a->id], $this->a);

    expect(viewerLogIds($this->adminA, '?log_name=schedules'))->toBe([$session]);
});

// ---------------------------------------------------------------- tidak berubah untuk non-Admin (P4)

it('P4, D-439, D-555, D-581: Superadmin tetap melihat semua catatan, termasuk tanpa cabang dan medis; pemegang audit-log.view non-Admin tidak melihat apa pun (403)', function () {
    $holder = User::factory()->withCurrentConsent()->create()->givePermissionTo('audit-log.view');
    $ids = [
        logRow('schedules', 'update_session', ['branch_id' => $this->a->id]),
        logRow('schedules', 'update_session', ['branch_id' => $this->b->id]),
        logRow('medical-records', 'save_medical_record', []),
        logRow('auth', 'login', ['user_id' => $this->actor->id]),
        Activity::query()->create(['log_name' => 'consents', 'description' => 'publish_consent_text', 'properties' => []])->id,
    ];

    expect(viewerLogIds($this->superadmin))->toEqualCanonicalizing($ids)
        ->and($this->actingAs($holder)->get('/admin/audit-log')->status())->toBe(403);
});

// ---------------------------------------------------------------- performa

it('D-218, D-244 (5): jumlah query halaman Admin tetap saat catatan bertambah (EXISTS tanpa query per baris)', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->adminA)->get('/admin/audit-log')->assertOk();
        $total = collect(DB::getQueryLog())->count();
        DB::disableQueryLog();

        return $total;
    };
    logRow('schedules', 'update_session', ['branch_id' => $this->a->id]);
    $count(); // pemanasan cache izin Spatie
    $few = $count();
    foreach (range(1, 18) as $i) {
        logRow('schedules', 'update_session', ['branch_id' => $this->a->id]);
        logRow('access', 'update_doctor_branch_status', ['scope' => ['branch_id' => $this->a->id]]);
    }

    expect($count())->toBe($few);
});
