<?php

use App\Enums\AccountStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Admin cabang mengurus akun dokter dan asisten cabangnya di `admin/users` (MT-T10.4-03). Harapan dari D-242 butir 3c, D-244 butir 2
| (users.manage dipasang ke role admin bersama lingkupnya), P3 (akun pasien tidak diurus di admin/users), P4 (pemegang non-Admin
| tetap global), D-213/D-220 (ubah role dan izin, membuat akun, ganti nomor HP tetap Superadmin; Superadmin dan akun sendiri tidak
| tersentuh). "Akun di cabangnya": dokter dengan pasangan `doctor_branches` AKTIF di cabang Admin; asisten dengan assignment
| status Active di cabang Admin; akun ber-role admin/superadmin tidak pernah; objek di luar lingkup = 404.
*/

beforeEach(function () {
    // Nama akun di fixture dibuat tetap (tanpa Faker) agar tes cari tidak bertabrakan dengan nama acak yang kebetulan memuat kata kunci [D-401, D-548; 06-testing-konvensi.md#nilai-tetap-pada-test-pencarian].
    $doctorOf = fn (string $account, string $displayName): Doctor => Doctor::factory()->for(User::factory()->state(['name' => $account]), 'user')->create(['display_name' => $displayName]);

    $clinic = Clinic::factory()->create();
    $this->a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $this->b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);

    $this->doctorA = $doctorOf('Akun Dokter Alpha', 'drg. Alpha');
    $this->doctorB = $doctorOf('Akun Dokter Beta', 'drg. Beta');
    $this->doctorBoth = $doctorOf('Akun Dokter Lintas', 'drg. Lintas');
    $this->doctorInactivePair = $doctorOf('Akun Dokter Nonaktif', 'drg. Pasangan Nonaktif');
    foreach ([[$this->doctorA, $this->a], [$this->doctorB, $this->b], [$this->doctorBoth, $this->a], [$this->doctorBoth, $this->b]] as [$doctor, $branch]) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    }
    DoctorBranch::factory()->create(['doctor_id' => $this->doctorInactivePair->id, 'branch_id' => $this->a->id, 'is_active' => false]);

    $assign = fn (Doctor $doctor, Branch $branch, string $status, string $name): User => tap(User::factory()->create(['name' => $name]), function (User $assistant) use ($doctor, $branch, $status): void {
        DoctorAssistantAssignment::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'assistant_user_id' => $assistant->id, 'status' => $status]);
    });
    $this->assistantA = $assign($this->doctorA, $this->a, 'active', 'Akun Asisten Alpha');
    $this->assistantPending = $assign($this->doctorA, $this->a, 'pending_configuration', 'Akun Asisten Menunggu');
    $this->assistantRevoked = $assign($this->doctorA, $this->a, 'revoked', 'Akun Asisten Dicabut');
    $this->assistantB = $assign($this->doctorB, $this->b, 'active', 'Akun Asisten Beta');
    // Akun ganda: dokter di cabang B, sekaligus asisten Active di cabang A → masuk lingkup lewat assignment.
    $dualDoctor = $doctorOf('Akun Dokter Ganda', 'drg. Ganda');
    DoctorBranch::factory()->create(['doctor_id' => $dualDoctor->id, 'branch_id' => $this->b->id]);
    $this->dual = $dualDoctor->user;
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->a->id, 'assistant_user_id' => $this->dual->id, 'status' => 'active']);

    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->a)->create(['name' => 'Admin Alpha']);
    $this->otherAdminA = User::factory()->withCurrentConsent()->adminOf($this->a)->create(['name' => 'Admin Alpha Dua']);
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create(['name' => 'Admin Tanpa Cabang']);
    $this->superadmin = User::factory()->withCurrentConsent()->create(['name' => 'Akun Superadmin'])->assignRole('superadmin');
    $this->primary = User::factory()->primarySuperadmin()->create(['name' => 'Superadmin Utama']);
    $this->patient = User::factory()->create(['name' => 'Pasien Uji'])->assignRole('patient');
    $this->holder = User::factory()->withCurrentConsent()->create(['name' => 'Pemegang Kelola Akun'])->assignRole('doctor')->givePermissionTo('users.manage');
    $this->body = ['verification_method' => 'Menunjukkan KTP asli', 'reason' => 'Lupa password'];
});

/** @return list<int> */
function adminListedUserIds(User $viewer, string $query = ''): array
{
    return collect(test()->actingAs($viewer)->get('/admin/users'.$query)->assertOk()->inertiaProps('users.data'))->pluck('id')->map(fn ($id): int => (int) $id)->all();
}

// ---------------------------------------------------------------- izin dan gerbang

it('D-244 (2), D-242 (3c): role admin memegang users.manage; Admin tanpa cabang tetap 403; tanpa tombol Tambah (can_manage_all false)', function () {
    expect($this->adminA->can('users.manage'))->toBeTrue();

    $this->actingAs($this->adminA)->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/users')->where('can_manage_all', false));
    $this->actingAs($this->adminNone)->get('/admin/users')->assertForbidden();
    $this->actingAs($this->superadmin)->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can_manage_all', true));
});

// ---------------------------------------------------------------- daftar

it('D-242 (3c), P3, D-289: daftar Admin hanya dokter dengan pasangan aktif dan asisten Active di cabangnya (akun ganda ikut); pasien, Admin, Superadmin tidak', function () {
    $ids = adminListedUserIds($this->adminA);

    expect($ids)->toEqualCanonicalizing([$this->doctorA->user_id, $this->doctorBoth->user_id, $this->assistantA->id, $this->dual->id])
        ->and($ids)->not->toContain($this->doctorB->user_id, $this->doctorInactivePair->user_id, $this->assistantPending->id, $this->assistantRevoked->id, $this->assistantB->id)
        ->and($ids)->not->toContain($this->patient->id, $this->otherAdminA->id, $this->adminA->id, $this->superadmin->id, $this->primary->id, $this->holder->id);
});

it('D-242 (3c), D-289: akun nonaktif di cabangnya tetap tampil (agar bisa diaktifkan kembali) dan filter cari/role/status bekerja di dalam lingkup', function () {
    $this->assistantA->update(['account_status' => AccountStatus::Inactive]);
    $this->doctorA->user->update(['name' => 'Rina Dokter']);
    $this->assistantA->update(['name' => 'Sari Asisten']);

    expect(adminListedUserIds($this->adminA))->toContain($this->assistantA->id)
        ->and(adminListedUserIds($this->adminA, '?role=doctor'))->toEqualCanonicalizing([$this->doctorA->user_id, $this->doctorBoth->user_id, $this->dual->id])
        ->and(adminListedUserIds($this->adminA, '?role=assistant'))->toEqualCanonicalizing([$this->assistantA->id, $this->dual->id])
        ->and(adminListedUserIds($this->adminA, '?q=Rina'))->toBe([$this->doctorA->user_id])
        ->and(adminListedUserIds($this->adminA, '?q=Pasien'))->toBe([])
        ->and(adminListedUserIds($this->adminA, '?role=patient'))->toBe([]);
});

it('D-242 (3c): pilihan filter role Admin hanya Dokter dan Asisten', function () {
    $names = collect($this->actingAs($this->adminA)->get('/admin/users')->inertiaProps('role_options'))->pluck('name')->all();

    expect($names)->toEqualCanonicalizing(['doctor', 'assistant'])
        ->and($this->actingAs($this->adminA)->get('/admin/users')->inertiaProps('permission_options'))->toBe([])
        ->and($this->actingAs($this->adminA)->get('/admin/users')->inertiaProps('branch_options'))->toBe([]);
});

it('D-242 (3c), D-289: flag aksi baris Admin — reset dan status true; ubah akses dan ganti nomor HP false', function () {
    $rows = collect($this->actingAs($this->adminA)->get('/admin/users')->inertiaProps('users.data'));

    expect($rows)->not->toBeEmpty()
        ->and($rows->every(fn (array $row): bool => $row['can_reset_password'] === true && $row['can_update_status'] === true
            && $row['can_update_access'] === false && $row['can_change_phone'] === false))->toBeTrue();
});

it('D-242 (3c): jumlah query daftar Admin tetap saat akun bertambah (tanpa N+1)', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->adminA)->get('/admin/users')->assertOk();
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    };
    $count(); // pemanasan cache izin Spatie
    $few = $count();
    foreach (range(1, 8) as $i) {
        $doctor = Doctor::factory()->create();
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->a->id]);
        DoctorAssistantAssignment::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->a->id, 'assistant_user_id' => User::factory()->create()->id, 'status' => 'active']);
    }

    expect($count())->toBe($few);
});

it('P4, D-220 (1), D-286, D-289: pemegang users.manage non-Admin tetap melihat semua akun, termasuk pasien dan Admin, dan tombol Tambah', function () {
    // Fixture melebihi satu halaman (bawaan 10, D-286): satu halaman terbesar (`MAX_PER_PAGE`) memuat semua akun agar lingkup global terbukti.
    $ids = adminListedUserIds($this->holder, '?per_page='.ListPagination::MAX_PER_PAGE);

    expect($ids)->toContain($this->patient->id, $this->adminA->id, $this->superadmin->id, $this->doctorB->user_id);
    $this->actingAs($this->holder)->get('/admin/users')->assertInertia(fn (Assert $page) => $page->where('can_manage_all', true));
});

// ---------------------------------------------------------------- aksi yang diizinkan

it('D-242 (3c), D-204: Admin membuat kode reset password untuk dokter dan asisten cabangnya', function (string $key) {
    $target = $this->{$key} instanceof Doctor ? $this->{$key}->user : $this->{$key};

    $this->actingAs($this->adminA)->postJson(route('admin.users.password-reset.store', $target), $this->body)->assertCreated()->assertJsonStructure(['code', 'valid_minutes']);

    $this->assertDatabaseCount('manual_password_resets', 1);
})->with(['doctorA', 'assistantA', 'doctorBoth', 'dual']);

it('D-242 (3c), D-213: Admin menonaktifkan lalu mengaktifkan kembali akun dokter dan asisten cabangnya', function (string $key) {
    $target = $this->{$key} instanceof Doctor ? $this->{$key}->user : $this->{$key};

    $this->actingAs($this->adminA)->patchJson(route('admin.users.status.update', $target), ['account_status' => 'inactive'])->assertRedirect();
    expect($target->refresh()->account_status)->toBe(AccountStatus::Inactive);

    $this->patchJson(route('admin.users.status.update', $target), ['account_status' => 'active'])->assertRedirect();
    expect($target->refresh()->account_status)->toBe(AccountStatus::Active);
})->with(['doctorA', 'assistantA']);

// ---------------------------------------------------------------- aksi yang ditolak (404 di luar lingkup)

it('D-242 (3c), D-220 (1): Admin ditolak 404 tanpa perubahan atau audit terhadap akun di luar lingkup — cabang lain, pasangan nonaktif, asisten belum aktif/dicabut, pasien, Admin lain, Superadmin, akun sendiri', function (string $key) {
    $target = match ($key) {
        'doctorB' => $this->doctorB->user, 'doctorInactivePair' => $this->doctorInactivePair->user, 'assistantB' => $this->assistantB,
        'assistantPending' => $this->assistantPending, 'assistantRevoked' => $this->assistantRevoked, 'patient' => $this->patient,
        'otherAdminA' => $this->otherAdminA, 'superadmin' => $this->superadmin, 'primary' => $this->primary, 'self' => $this->adminA,
    };
    $this->actingAs($this->adminA);

    $this->postJson(route('admin.users.password-reset.store', $target), $this->body)->assertNotFound();
    $this->patchJson(route('admin.users.status.update', $target), ['account_status' => 'inactive'])->assertNotFound();

    expect($target->refresh()->account_status)->toBe(AccountStatus::Active);
    $this->assertDatabaseCount('manual_password_resets', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with(['doctorB', 'doctorInactivePair', 'assistantB', 'assistantPending', 'assistantRevoked', 'patient', 'otherAdminA', 'superadmin', 'primary', 'self']);

it('D-213, D-248: ubah role/izin, membuat akun, dan ganti nomor HP tetap hanya Superadmin — Admin 403 walau akun dalam lingkup', function () {
    $this->doctorA->user->update(['account_status' => AccountStatus::Inactive]);
    $this->actingAs($this->adminA);

    $this->putJson(route('admin.users.access.update', $this->assistantA), ['roles' => ['assistant'], 'permissions' => ['queue.manage']])->assertForbidden();
    $this->postJson(route('admin.users.store'), ['name' => 'Asisten Baru', 'phone' => '081200000099'])->assertForbidden();
    $this->patchJson(route('admin.users.phone.update', $this->doctorA->user), ['phone' => '081299990000', 'reason' => 'Nomor lama hilang'])->assertForbidden();

    expect($this->assistantA->refresh()->getDirectPermissions())->toHaveCount(0)
        ->and(User::query()->where('name', 'Asisten Baru')->exists())->toBeFalse()
        ->and($this->doctorA->user->refresh()->phone)->not->toBe('6281299990000');
});

// ---------------------------------------------------------------- P3: pasien lewat halaman pasien petugas

it('P3, D-204: reset password akun pasien tetap lewat halaman pasien (patients.manage) dan tidak lewat admin/users', function () {
    $session = AppointmentSession::factory()->create(['branch_id' => $this->a->id, 'doctor_id' => $this->doctorA->id]);
    $appointment = Appointment::factory()->create(['appointment_session_id' => $session->id]);
    $appointment->patient->update(['account_user_id' => $this->patient->id]);

    $this->actingAs($this->adminA)->postJson(route('staff.patients.password-reset.store', $appointment->patient), $this->body)->assertCreated();
    $this->postJson(route('admin.users.password-reset.store', $this->patient), $this->body)->assertNotFound();
    $this->assertDatabaseCount('manual_password_resets', 1);
});

// ---------------------------------------------------------------- audit per cabang

it('D-244 (5), D-242 (3d): reset dan status oleh Admin dicatat seperti biasa dan tampil di riwayat cabang Admin, tidak di cabang lain', function () {
    $this->actingAs($this->adminA)->postJson(route('admin.users.password-reset.store', $this->assistantA), $this->body)->assertCreated();
    $this->patchJson(route('admin.users.status.update', $this->assistantA), ['account_status' => 'inactive'])->assertRedirect();
    $adminB = User::factory()->withCurrentConsent()->adminOf($this->b)->create();

    $descriptions = fn (User $viewer): array => collect($this->actingAs($viewer)->get('/admin/audit-log')->assertOk()->inertiaProps('logs.data'))->pluck('description')->all();

    expect(Activity::query()->count())->toBe(2)
        ->and($descriptions($this->adminA))->toEqualCanonicalizing(['issue_manual_password_reset', 'update_account_status'])
        ->and($descriptions($adminB))->toBe([]);
});
