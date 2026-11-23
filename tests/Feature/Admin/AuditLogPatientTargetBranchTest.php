<?php

use App\Actions\Audit\BackfillActivityLogBranches;
use App\Actions\Auth\IssueManualPasswordReset;
use App\Actions\Patients\CreateTemporaryAccount;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Riwayat Admin: reset password dan akun sementara milik PASIEN (MT-T11.10-04). Harapan dari D-251 butir 6, D-244 P3/P7, D-128
| (rancangan disetujui orchestrator): catatan BARU `issue_manual_password_reset` dan `create_temporary_account` yang targetnya pasien
| (hanya role patient) dipetakan ke cabang PELAKU saat ditulis — Admin: cabang yang ia pegang; dokter: cabang praktik aktif;
| asisten: cabang assignment Active; Superadmin dan pemegang izin tanpa role: tanpa cabang; akun ganda: gabungan. Tampil di
| riwayat Admin cabang itu saja. Target staf tetap aturan jenis C (cabang target). Catatan lama tidak diisi ulang.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 03:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $this->b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->c = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Gamma']);
    $this->docA = Doctor::factory()->create(['user_id' => User::factory()->withCurrentConsent()->create()->id]);
    DoctorBranch::factory()->create(['doctor_id' => $this->docA->id, 'branch_id' => $this->a->id]);
    DoctorBranch::factory()->create(['doctor_id' => $this->docA->id, 'branch_id' => $this->c->id, 'is_active' => false]);
    $this->docB = Doctor::factory()->create(['user_id' => User::factory()->withCurrentConsent()->create()->id]);
    DoctorBranch::factory()->create(['doctor_id' => $this->docB->id, 'branch_id' => $this->b->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->docA->id, 'branch_id' => $this->a->id]);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->a)->create();
    $this->adminB = User::factory()->withCurrentConsent()->adminOf($this->b)->create();
    $this->assistantA = User::factory()->withCurrentConsent()->assistantOf($this->docA, $this->a)->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->holder = User::factory()->withCurrentConsent()->create();
    $this->holder->givePermissionTo(['patients.manage', 'audit-log.view']);
    $this->patientUser = User::factory()->withCurrentConsent()->create(['phone' => '6281234567890'])->assignRole('patient');
});

/** @return list<int> */
function patientTargetBranchesOf(Activity $log): array
{
    return DB::table('activity_log_branches')->where('activity_log_id', $log->id)->orderBy('branch_id')->pluck('branch_id')->map(fn ($id): int => (int) $id)->all();
}

function patientTargetReset(User $actor, User $target): Activity
{
    app(IssueManualPasswordReset::class)->handle($target, $actor, 'Menunjukkan KTP asli di loket', 'Pasien lupa password');

    return Activity::query()->where('description', 'issue_manual_password_reset')->latest('id')->firstOrFail();
}

function patientTargetTemporary(User $actor, AppointmentSession $session, string $phone): Activity
{
    app(CreateTemporaryAccount::class)->handle(['name' => 'Pasien Sementara', 'phone' => $phone], $actor, $session);

    return Activity::query()->where('description', 'create_temporary_account')->latest('id')->firstOrFail();
}

function patientTargetViewerIds(User $viewer): array
{
    $all = [];
    $page = 1;
    do {
        $response = test()->actingAs($viewer)->get('/admin/audit-log?page='.$page)->assertOk();
        $all = [...$all, ...collect($response->inertiaProps('logs.data'))->pluck('id')->map(fn ($id): int => (int) $id)->all()];
        $last = (int) $response->inertiaProps('logs.meta.last_page');
    } while (++$page <= $last);

    return $all;
}

dataset('pelaku reset dan akun sementara pasien', [
    'Admin cabang A' => ['adminA', ['a']],
    'dokter praktik aktif di A (pasangan nonaktif di C tidak ikut)' => ['docAUser', ['a']],
    'asisten assignment Active di A' => ['assistantA', ['a']],
    'Superadmin' => ['superadmin', []],
    'pemegang izin tanpa role' => ['holder', []],
]);

it('D-251 (6): reset password pasien oleh tiap jenis pelaku dipetakan ke cabang pelaku saat ditulis', function (string $actorKey, array $branchKeys) {
    $actor = $actorKey === 'docAUser' ? $this->docA->user : $this->{$actorKey};

    $log = patientTargetReset($actor, $this->patientUser);

    expect(patientTargetBranchesOf($log))->toBe(collect($branchKeys)->map(fn (string $key): int => $this->{$key}->id)->sort()->values()->all());
})->with('pelaku reset dan akun sementara pasien');

it('D-251 (6): akun sementara pasien oleh tiap jenis pelaku dipetakan ke cabang pelaku saat ditulis', function (string $actorKey, array $branchKeys) {
    $actor = $actorKey === 'docAUser' ? $this->docA->user : $this->{$actorKey};

    if ($actorKey === 'holder') {
        // Pemegang izin tanpa role tidak bisa mengoperasikan sesi (Policy); penulisan log dibuktikan langsung.
        activity('auth')->causedBy($actor)->performedOn($this->patientUser)->withProperties(['user_id' => $this->patientUser->id, 'result' => 'success', 'method' => 'staff_patient'])->log('create_temporary_account');
        $log = Activity::query()->latest('id')->firstOrFail();
    } else {
        $log = patientTargetTemporary($actor, $this->session, '08124000'.rand(1000, 9999));
    }

    expect(patientTargetBranchesOf($log))->toBe(collect($branchKeys)->map(fn (string $key): int => $this->{$key}->id)->sort()->values()->all());
})->with('pelaku reset dan akun sementara pasien');

it('D-251 (6): akun ganda = gabungan cabang tiap perannya; Superadmin menang atas peran lain (tanpa cabang)', function () {
    $dual = $this->docB->user;
    $dual->assignRole('admin');
    $dual->adminBranches()->attach($this->a->id);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->docA->id, 'assistant_user_id' => $dual->id, 'branch_id' => $this->c->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    $dual->assignRole('assistant');

    expect(patientTargetBranchesOf(patientTargetReset($dual, $this->patientUser)))->toBe(collect([$this->a->id, $this->b->id, $this->c->id])->sort()->values()->all());

    $dual->assignRole('superadmin');
    expect(patientTargetBranchesOf(patientTargetReset($dual->refresh(), $this->patientUser)))->toBe([]);
});

it('D-251 (6): reset lewat halaman pasien petugas (HTTP) oleh dokter dan asisten menulis cabang pelaku', function () {
    $patient = Patient::factory()->create(['account_user_id' => $this->patientUser->id, 'relationship_to_account' => 'self']);
    Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $this->session->id]);
    $body = ['verification_method' => 'Menunjukkan KTP asli di loket', 'reason' => 'Pasien lupa password dan WhatsApp tidak aktif'];

    foreach ([$this->docA->user, $this->assistantA] as $actor) {
        $this->actingAs($actor)->postJson(route('staff.patients.password-reset.store', $patient), $body)->assertCreated();
        $log = Activity::query()->where('description', 'issue_manual_password_reset')->latest('id')->firstOrFail();
        expect(patientTargetBranchesOf($log))->toBe([$this->a->id]);
    }
});

it('D-251 (6): Admin cabang A melihatnya di audit log, Admin B tidak, Superadmin melihat semua; isi tanpa kode reset', function () {
    $reset = patientTargetReset($this->adminA, $this->patientUser);
    $temporary = patientTargetTemporary($this->adminA, $this->session, '081240009999');
    $bySuper = patientTargetReset($this->superadmin, $this->patientUser);

    expect(patientTargetViewerIds($this->adminA))->toEqualCanonicalizing([$reset->id, $temporary->id]);
    expect(patientTargetViewerIds($this->adminB))->toBe([]);
    expect(patientTargetViewerIds($this->superadmin))->toContain($reset->id, $temporary->id, $bySuper->id);

    $this->actingAs($this->adminA)->get('/admin/audit-log')->assertInertia(function (Assert $page) {
        $json = json_encode($page->toArray()['props']['logs']['data']);
        // `manual_code` adalah nama metode, bukan kode reset; kode, hash, dan nomor HP tidak boleh ada.
        expect($json)->not->toContain('"code"')->not->toContain('code_hash')->not->toContain('6281234567890');
    });
});

it('D-251 (6): dokter dan asisten tidak melihat catatan ini di Audit log (auth bukan jenis D-250)', function () {
    patientTargetReset($this->docA->user, $this->patientUser);
    patientTargetTemporary($this->assistantA, $this->session, '081240008888');

    expect(patientTargetViewerIds($this->docA->user))->toBe([])->and(patientTargetViewerIds($this->assistantA))->toBe([]);
});

it('D-251 (6): target staf tetap aturan jenis C (cabang TARGET), bukan cabang pelaku', function () {
    $assistantTarget = User::factory()->create()->assignRole('assistant');
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->docB->id, 'assistant_user_id' => $assistantTarget->id, 'branch_id' => $this->b->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);

    expect(patientTargetBranchesOf(patientTargetReset($this->superadmin, $this->docA->user)))->toBe([$this->a->id]);
    expect(patientTargetBranchesOf(patientTargetReset($this->superadmin, $assistantTarget)))->toBe([$this->b->id]);
    // Pasien yang juga staf = bukan target pasien murni: aturan target (cabang akun stafnya), bukan cabang pelaku.
    $patientAssistant = User::factory()->create()->assignRole(['patient', 'assistant']);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->docB->id, 'assistant_user_id' => $patientAssistant->id, 'branch_id' => $this->b->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    expect(patientTargetBranchesOf(patientTargetReset($this->adminA, $patientAssistant)))->toBe([$this->b->id]);
});

it('D-251 (6): catatan lama tanpa baris tetap tidak tampil bagi Admin dan backfill tidak menambah baris untuk catatan ini', function () {
    $old = Activity::query()->create(['log_name' => 'auth', 'description' => 'issue_manual_password_reset', 'properties' => ['user_id' => $this->patientUser->id, 'result' => 'issued'],
        'subject_type' => $this->patientUser->getMorphClass(), 'subject_id' => $this->patientUser->id, 'causer_type' => $this->adminA->getMorphClass(), 'causer_id' => $this->adminA->id]);

    expect(app(BackfillActivityLogBranches::class)->handle())->toBe(0);
    expect(patientTargetBranchesOf($old))->toBe([])->and(patientTargetViewerIds($this->adminA))->not->toContain($old->id);
});

it('D-251 (6), gagal-tertutup: dokter berprofil tanpa pasangan aktif dan asisten tanpa assignment Active = tanpa cabang', function () {
    DoctorBranch::query()->where('doctor_id', $this->docA->id)->update(['is_active' => false]);
    $idleAssistant = User::factory()->create()->assignRole('assistant');
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->docA->id, 'assistant_user_id' => $idleAssistant->id, 'branch_id' => $this->a->id, 'status' => AssignmentStatus::Revoked, 'revoked_at' => now()]);

    expect(patientTargetBranchesOf(patientTargetReset($this->docA->user, $this->patientUser)))->toBe([])
        ->and(patientTargetBranchesOf(patientTargetReset($idleAssistant, $this->patientUser)))->toBe([]);
});
