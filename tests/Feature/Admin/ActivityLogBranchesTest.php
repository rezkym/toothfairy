<?php

use App\Actions\Audit\BackfillActivityLogBranches;
use App\Actions\Audit\ResolveActivityBranchIds;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\Audit\BranchAuditScope;
use App\Support\Audit\LogActivityWithBranches;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/*
| Penulisan, backfill, dan retensi tabel penghubung `activity_log_branches` (MT-T10.4-04). Harapan dari D-244 butir 5 + P7
| (rancangan disetujui orchestrator): `LogActivityAction` kustom (config `activitylog.actions.log_activity`) mengisi baris cabang
| di transaksi penulis log, tanpa mengubah penulis; urutan penentu: scope.branch_id -> scope.branch_ids -> properties.branch_id
| -> before/after.branch_ids -> sesi -> subject Branch -> pengguna target (jenis C, hanya saat tulis); hanya jenis P7 yang diberi
| baris; medical-* tidak pernah; backfill idempoten hanya jenis A/B; retensi menghapus baris penghubung lewat FK cascade.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 03:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $this->b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->c = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Gamma']);
    $this->actor = User::factory()->create()->assignRole('superadmin');
});

/** @return list<int> */
function branchesOfLog(Activity $log): array
{
    return DB::table('activity_log_branches')->where('activity_log_id', $log->id)->orderBy('branch_id')->pluck('branch_id')->map(fn ($id): int => (int) $id)->all();
}

/** @param array<string, mixed> $properties */
function writeLog(string $logName, string $description, array $properties = [], ?Model $subject = null, ?User $causer = null): Activity
{
    $logger = activity($logName)->causedBy($causer)->withProperties($properties);
    if ($subject !== null) {
        $logger->performedOn($subject);
    }
    $logger->log($description);

    return Activity::query()->latest('id')->firstOrFail();
}

function doctorIn(Branch ...$branches): Doctor
{
    $doctor = Doctor::factory()->create();
    foreach ($branches as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    }

    return $doctor;
}

// ---------------------------------------------------------------- pemasangan

it('D-244 (5): config memasang Action kustom dan penulisan lewat activity() mengisi baris penghubung (vendor memanggil save())', function () {
    expect(config('activitylog.actions.log_activity'))->toBe(LogActivityWithBranches::class);

    $log = writeLog('branches', 'update_branch', ['branch_id' => $this->a->id, 'before' => [], 'after' => []], $this->a, $this->actor);

    expect(branchesOfLog($log))->toBe([$this->a->id]);
});

// ---------------------------------------------------------------- jenis A / B

it('D-244 (5) A: scope.branch_id (undangan, praktik dokter di cabang) menjadi cabang catatan', function (string $description) {
    $log = writeLog('access', $description, ['scope' => ['branch_id' => $this->b->id]], null, $this->actor);

    expect(branchesOfLog($log))->toBe([$this->b->id]);
})->with(['create_assistant_invite', 'revoke_assistant_invite', 'revoke_assignment', 'update_doctor_branch_status']);

it('D-600, D-244 (5) A: lima aksi delegasi edit di kelompok medical-edit-rights memakai scope.branch_id sebagai cabang catatan, sama seperti dulu di access', function (string $description) {
    $log = writeLog('medical-edit-rights', $description, ['scope' => ['branch_id' => $this->b->id]], null, $this->actor);

    expect(branchesOfLog($log))->toBe([$this->b->id]);
})->with(['grant_medical_edit_delegation', 'revoke_medical_edit_delegation', 'request_medical_edit_delegation', 'approve_medical_edit_delegation_request', 'reject_medical_edit_delegation_request']);

it('D-244 (5) A: scope.branch_ids (dokter baru di beberapa cabang) = satu baris per cabang', function () {
    $user = User::factory()->create();
    $log = writeLog('access', 'assign_role', ['scope' => ['doctor_id' => 1, 'branch_ids' => [$this->b->id, $this->a->id]]], $user, $this->actor);

    expect(branchesOfLog($log))->toBe([$this->a->id, $this->b->id]);
});

it('D-244 (5) A: properties.branch_id (jadwal, pengecualian, sesi) menjadi cabang catatan', function (string $description) {
    $log = writeLog('schedules', $description, ['branch_id' => $this->a->id, 'doctor_id' => 1], null, $this->actor);

    expect(branchesOfLog($log))->toBe([$this->a->id]);
})->with(['create_practice_schedule', 'update_schedule_exception', 'create_manual_session']);

it('D-244 (5) A/multi: update_doctor_branches = gabungan cabang sebelum dan sesudah (dokter pindah X ke Y = baris X dan Y)', function () {
    $user = User::factory()->create();
    $log = writeLog('access', 'update_doctor_branches', [
        'scope' => ['doctor_id' => 9], 'before' => ['branch_ids' => [$this->a->id, $this->b->id]], 'after' => ['branch_ids' => [$this->b->id, $this->c->id]],
    ], $user, $this->actor);

    expect(branchesOfLog($log))->toBe([$this->a->id, $this->b->id, $this->c->id]);
});

it('D-244 (5) B: pembatalan pendaftaran memakai cabang sesi; pindah jadwal = cabang kedua sesi (1-2 baris)', function () {
    $sessionA = AppointmentSession::factory()->create(['branch_id' => $this->a->id]);
    $sessionB = AppointmentSession::factory()->create(['branch_id' => $this->b->id]);
    $appointment = Appointment::factory()->create(['appointment_session_id' => $sessionA->id]);

    $cancel = writeLog('appointments', 'cancel_appointment', ['appointment_session_id' => $sessionA->id, 'before' => ['status' => 'registered'], 'after' => ['status' => 'cancelled']], $appointment, $this->actor);
    $moveAcross = writeLog('appointments', 'reschedule_appointment', [
        'before' => ['appointment_id' => 1, 'appointment_session_id' => $sessionA->id], 'after' => ['appointment_id' => 2, 'appointment_session_id' => $sessionB->id],
    ], $appointment, $this->actor);
    $moveSame = writeLog('appointments', 'reschedule_appointment', [
        'before' => ['appointment_session_id' => $sessionA->id], 'after' => ['appointment_session_id' => $sessionA->id],
    ], $appointment, $this->actor);

    expect(branchesOfLog($cancel))->toBe([$this->a->id])
        ->and(branchesOfLog($moveAcross))->toBe([$this->a->id, $this->b->id])
        ->and(branchesOfLog($moveSame))->toBe([$this->a->id]);
});

// ---------------------------------------------------------------- jenis C (pengguna target, saat tulis)

it('D-244 (5) C: nonaktif dokter dan toleransi keterlambatan = cabang AKTIF dokter saat tulis (pasangan nonaktif tidak ikut)', function () {
    $doctor = doctorIn($this->a, $this->b, $this->c);
    DoctorBranch::query()->where('doctor_id', $doctor->id)->where('branch_id', $this->c->id)->update(['is_active' => false]);

    $status = writeLog('access', 'update_doctor_status', ['scope' => ['doctor_id' => $doctor->id], 'before' => ['is_active' => true], 'after' => ['is_active' => false]], $doctor->user, $this->actor);
    $tolerance = writeLog('doctor-settings', 'update_late_tolerance', ['doctor_id' => $doctor->id, 'before' => ['late_after_minutes' => 5], 'after' => ['late_after_minutes' => 10]], $doctor, $this->actor);

    expect(branchesOfLog($status))->toBe([$this->a->id, $this->b->id])->and(branchesOfLog($tolerance))->toBe([$this->a->id, $this->b->id]);
});

it('D-244 (5) C: akun asisten = cabang assignment berstatus Active saja; akun dokter = cabang aktif dokter', function () {
    $assistant = User::factory()->create()->assignRole('assistant');
    $doctor = doctorIn($this->a);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->a->id, 'assistant_user_id' => $assistant->id, 'status' => 'active', 'configured_at' => now()]);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->b->id, 'assistant_user_id' => $assistant->id, 'status' => 'revoked', 'revoked_at' => now()]);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->c->id, 'assistant_user_id' => $assistant->id, 'status' => 'pending_configuration']);

    $status = writeLog('access', 'update_account_status', ['scope' => ['assignment_ids' => []], 'before' => ['account_status' => 'active'], 'after' => ['account_status' => 'inactive']], $assistant, $this->actor);
    $reset = writeLog('auth', 'issue_manual_password_reset', ['user_id' => $doctor->user_id, 'result' => 'issued'], $doctor->user, $this->actor);

    expect(branchesOfLog($status))->toBe([$this->a->id])->and(branchesOfLog($reset))->toBe([$this->a->id]);
});

it('D-244 (5) C, Q3: akun Admin = cabang Admin saat tulis ditambah id cabang pada before/after.branches', function () {
    $admin = User::factory()->adminOf($this->b)->create();
    $log = writeLog('access', 'update_user_access', [
        'scope' => ['assignment_ids' => []],
        'before' => ['roles' => ['admin'], 'branches' => [['id' => $this->a->id, 'name' => 'Cabang Alpha']]],
        'after' => ['roles' => ['admin'], 'branches' => [['id' => $this->b->id, 'name' => 'Cabang Beta']]],
    ], $admin, $this->actor);

    expect(branchesOfLog($log))->toBe([$this->a->id, $this->b->id]);
});

it('Q2, D-251 (6): reset password / akun sementara berobjek PASIEN oleh pelaku Superadmin tidak diberi cabang (gagal-tertutup; pelaku Admin/dokter/asisten: AuditLogPatientTargetBranchTest)', function () {
    $patientUser = User::factory()->create()->assignRole('patient');

    $reset = writeLog('auth', 'issue_manual_password_reset', ['user_id' => $patientUser->id, 'result' => 'issued'], $patientUser, $this->actor);
    $created = writeLog('auth', 'create_temporary_account', ['user_id' => $patientUser->id, 'result' => 'success', 'method' => 'staff_patient'], $patientUser, $this->actor);

    expect(branchesOfLog($reset))->toBe([])->and(branchesOfLog($created))->toBe([]);
});

// ---------------------------------------------------------------- tanpa baris

it('Q1, D-244 (5): log di luar P7 tidak diberi baris walau punya cabang di properti; auth hanya dua aksi', function (string $logName, string $description) {
    $doctor = doctorIn($this->a);
    $log = writeLog($logName, $description, ['branch_id' => $this->a->id, 'scope' => ['branch_id' => $this->a->id], 'user_id' => $doctor->user_id], $doctor->user, $this->actor);

    expect(branchesOfLog($log))->toBe([]);
})->with([
    'login' => ['auth', 'login'], 'change_password' => ['auth', 'change_password'], 'reset_password' => ['auth', 'reset_password'],
    'patients' => ['patients', 'update_patient_identity'], 'reports' => ['reports', 'export_operational_report'],
    'system-settings' => ['system-settings', 'update_system_setting'], 'consents' => ['consents', 'publish_consent_text'],
    'tooth-conditions' => ['tooth-conditions', 'create_tooth_condition'], 'treatments' => ['treatments', 'create_treatment'],
    'whatsapp' => ['whatsapp', 'reset_whatsapp_pairing'],
]);

it('D-242 3d, D-244 (5): medical-records dan medical-files TIDAK PERNAH diberi baris, walau properti memuat cabang dan sesinya jelas', function (string $logName, string $description) {
    $log = writeLog($logName, $description, ['branch_id' => $this->a->id, 'scope' => ['branch_id' => $this->a->id]], null, $this->actor);

    expect(branchesOfLog($log))->toBe([])->and(BranchAuditScope::isRecordedFor($log))->toBeFalse();
})->with([['medical-records', 'save_medical_record'], ['medical-records', 'view_cross_doctor_history'], ['medical-files', 'download_medical_file']]);

it('D-244 (5): baris penghubung ditulis di transaksi penulis log (rollback membatalkan log dan baris)', function () {
    $before = DB::table('activity_log_branches')->count();

    DB::transaction(function () {
        writeLog('branches', 'update_branch', ['branch_id' => $this->a->id], $this->a, $this->actor);
        DB::rollBack();
        DB::beginTransaction();
    });

    expect(DB::table('activity_log_branches')->count())->toBe($before)->and(Activity::query()->where('description', 'update_branch')->count())->toBe(0);
});

it('D-244 (5): penentu murni — certainOnly melewati jenis C; satu sumber aturan untuk tulis dan backfill', function () {
    $doctor = doctorIn($this->a);
    $log = Activity::query()->create(['log_name' => 'doctor-settings', 'description' => 'update_late_tolerance', 'properties' => ['doctor_id' => $doctor->id]]);
    $a = Activity::query()->create(['log_name' => 'schedules', 'description' => 'update_session', 'properties' => ['branch_id' => $this->b->id]]);
    $resolver = app(ResolveActivityBranchIds::class);

    expect($resolver->handle($log, certainOnly: false))->toBe([$this->a->id])
        ->and($resolver->handle($log, certainOnly: true))->toBe([])
        ->and($resolver->handle($a, certainOnly: true))->toBe([$this->b->id]);
});

// ---------------------------------------------------------------- backfill

/** Catatan lama ditulis langsung (tanpa Action kustom), seperti sebelum fitur ini ada. */
function legacyRow(string $logName, string $description, array $properties, ?Model $subject = null): Activity
{
    return Activity::query()->create([
        'log_name' => $logName, 'description' => $description, 'properties' => $properties,
        'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(),
    ]);
}

it('D-244 (5): backfill idempoten, hanya jenis A/B; jenis C/D dan medical-* tetap tanpa baris', function () {
    $doctor = doctorIn($this->a);
    $session = AppointmentSession::factory()->create(['branch_id' => $this->b->id]);
    $certainScope = legacyRow('access', 'update_doctor_branch_status', ['scope' => ['branch_id' => $this->a->id]]);
    $certainSchedule = legacyRow('schedules', 'update_session', ['branch_id' => $this->b->id]);
    $certainBranch = legacyRow('branches', 'update_branch', ['branch_id' => $this->c->id]);
    $certainSession = legacyRow('appointments', 'cancel_appointment', ['appointment_session_id' => $session->id]);
    $certainMulti = legacyRow('access', 'update_doctor_branches', ['scope' => ['doctor_id' => $doctor->id], 'before' => ['branch_ids' => [$this->a->id]], 'after' => ['branch_ids' => [$this->b->id]]]);
    $typeC = legacyRow('doctor-settings', 'update_late_tolerance', ['doctor_id' => $doctor->id], $doctor);
    $typeCAuth = legacyRow('auth', 'issue_manual_password_reset', ['user_id' => $doctor->user_id], $doctor->user);
    $typeD = legacyRow('auth', 'login', ['user_id' => $doctor->user_id]);
    $medical = legacyRow('medical-records', 'save_medical_record', ['branch_id' => $this->a->id]);

    $first = app(BackfillActivityLogBranches::class)->handle();
    $total = DB::table('activity_log_branches')->count();
    $second = app(BackfillActivityLogBranches::class)->handle();

    expect(branchesOfLog($certainScope))->toBe([$this->a->id])
        ->and(branchesOfLog($certainSchedule))->toBe([$this->b->id])
        ->and(branchesOfLog($certainBranch))->toBe([$this->c->id])
        ->and(branchesOfLog($certainSession))->toBe([$this->b->id])
        ->and(branchesOfLog($certainMulti))->toBe([$this->a->id, $this->b->id])
        ->and(branchesOfLog($typeC))->toBe([])->and(branchesOfLog($typeCAuth))->toBe([])
        ->and(branchesOfLog($typeD))->toBe([])->and(branchesOfLog($medical))->toBe([])
        ->and($first)->toBe(6)->and($total)->toBe(6)->and($second)->toBe(0)
        ->and(DB::table('activity_log_branches')->count())->toBe($total);
});

it('D-244 (5): backfill memproses banyak baris per batch tanpa melewatkan satu pun', function () {
    foreach (range(1, 1205) as $i) {
        legacyRow('schedules', 'update_session', ['branch_id' => $this->a->id]);
    }

    expect(app(BackfillActivityLogBranches::class)->handle())->toBe(1205)
        ->and(DB::table('activity_log_branches')->count())->toBe(1205);
});

// ---------------------------------------------------------------- retensi

it('D-220 (4), D-244 (5): retensi menghapus baris penghubung lewat cascade FK, tanpa yatim; log medis tetap', function () {
    $old = writeLog('branches', 'update_branch', ['branch_id' => $this->a->id], $this->a, $this->actor);
    $recent = writeLog('branches', 'update_branch', ['branch_id' => $this->b->id], $this->b, $this->actor);
    $medical = writeLog('medical-records', 'save_medical_record', ['branch_id' => $this->a->id], null, $this->actor);
    DB::table('activity_log')->whereIn('id', [$old->id, $medical->id])->update(['created_at' => now()->subDays(400)]);

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    expect(branchesOfLog($old))->toBe([])->and(Activity::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(branchesOfLog($recent))->toBe([$this->b->id])
        ->and(Activity::query()->whereKey($medical->id)->exists())->toBeTrue()
        ->and(DB::table('activity_log_branches')->whereNotIn('activity_log_id', DB::table('activity_log')->select('id'))->count())->toBe(0);
});
