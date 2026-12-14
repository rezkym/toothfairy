<?php

use App\Enums\AccountStatus;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;

/*
| Aksi pengguna per pelaku (MT-T8.6-01). Harapan dari: D-220 butir (1) + DL-59 + D-221 (tabel pelaku × target), D-213 (ubah role
| dan izin tetap hanya Superadmin; aturan nonaktif lain tetap), D-204 butir (2) yang digantikan (akun staf), TC-36, ACCESS-08/09.
| Aksi: R = reset password manual, A = ubah role dan izin, S = nonaktifkan/aktifkan. Selalu bukan akun sendiri.
*/

const UAR_BODY = ['verification_method' => 'Menunjukkan KTP asli', 'reason' => 'Lupa password'];

function uarUser(array $roles = [], array $permissions = []): User
{
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($roles);
    $user->givePermissionTo($permissions);

    return $user;
}

/** Pelaku menurut kunci tabel D-220 (1); pemegang izin langsung users.manage non-Admin tidak lagi berwenang (D-439, D-555). */
function uarActor(string $key): User
{
    return match ($key) {
        'primary' => User::factory()->withCurrentConsent()->primarySuperadmin()->create(),
        'other' => uarUser(['superadmin']),
        'admin' => uarUser(['admin'], ['users.manage']),
        'holder-doctor' => uarUser(['doctor'], ['users.manage']),
        'holder-assistant' => uarUser(['assistant'], ['users.manage']),
        'holder-patient' => uarUser(['patient'], ['users.manage']),
        'holder-norole' => uarUser([], ['users.manage']),
        'plain-doctor' => uarUser(['doctor']),
    };
}

function uarTarget(string $key, User $actor): User
{
    return match ($key) {
        'self' => $actor,
        'primary' => User::factory()->primarySuperadmin()->create(),
        'superadmin' => uarUser(['superadmin']),
        default => uarUser([$key]),
    };
}

function uarAllows(User $actor, string $ability, User $target): bool
{
    return Gate::forUser($actor)->allows($ability, $target);
}

dataset('matriks aksi pengguna D-220 (1)', function () {
    $nonSuperadmin = ['admin', 'doctor', 'assistant', 'patient'];
    $rows = [
        'Superadmin utama → diri sendiri' => ['primary', 'self', [false, false, false]],
        'Superadmin utama → Superadmin lain' => ['primary', 'superadmin', [true, true, true]],
        'Superadmin lain → Superadmin utama' => ['other', 'primary', [false, false, false]],
        'Superadmin lain → diri sendiri' => ['other', 'self', [false, false, false]],
        'Superadmin lain → Superadmin lain' => ['other', 'superadmin', [true, true, true]],
        'Admin tanpa cabang → Superadmin utama' => ['admin', 'primary', [false, false, false]],
        'Admin tanpa cabang → Superadmin lain' => ['admin', 'superadmin', [false, false, false]],
        'Admin tanpa cabang → diri sendiri' => ['admin', 'self', [false, false, false]],
    ];
    foreach ($nonSuperadmin as $target) {
        $rows["Superadmin utama → $target"] = ['primary', $target, [true, true, true]];
        $rows["Superadmin lain → $target"] = ['other', $target, [true, true, true]];
        // D-244 (3): pelaku 'admin' di sini tanpa cabang → ditolak gerbang untuk semua target; Admin ber-cabang: matriks terpisah di bawah (MT-T10.4-03).
        $rows["Admin tanpa cabang → $target"] = ['admin', $target, [false, false, false]];
    }
    foreach (['holder-doctor', 'holder-assistant', 'holder-patient', 'holder-norole'] as $holder) {
        $rows["$holder → Superadmin utama"] = [$holder, 'primary', [false, false, false]];
        $rows["$holder → Superadmin lain"] = [$holder, 'superadmin', [false, false, false]];
        $rows["$holder → diri sendiri"] = [$holder, 'self', [false, false, false]];
        $rows["$holder → admin"] = [$holder, 'admin', [false, false, false]]; // D-439: izin langsung tanpa role Superadmin ditolak
        $rows["$holder → patient"] = [$holder, 'patient', [false, false, false]];
    }
    foreach (['primary', 'superadmin', ...$nonSuperadmin] as $target) {
        $rows["dokter tanpa users.manage → $target"] = ['plain-doctor', $target, [false, false, false]];
    }

    return $rows;
});

it('D-220 (1), D-213: matriks policy resetPassword (R), updateAccess (A), updateStatus (S) per pelaku dan target', function (string $actorKey, string $targetKey, array $expected) {
    $actor = uarActor($actorKey);
    $target = uarTarget($targetKey, $actor);

    expect([
        uarAllows($actor, 'resetPassword', $target),
        uarAllows($actor, 'updateAccess', $target),
        uarAllows($actor, 'updateStatus', $target),
    ])->toBe($expected);
})->with('matriks aksi pengguna D-220 (1)');

// MT-T10.4-03, D-242 (3c), D-244 (2): Admin ber-cabang (role admin memegang users.manage). Lama: semua target ditolak (Admin tanpa cabang
// atau pemegang izin langsung). Baru: dokter/asisten di cabangnya boleh R dan S (bukan A); selain itu ditolak (A selalu hanya Superadmin).
dataset('matriks aksi Admin ber-cabang (D-242 3c)', [
    'dokter cabangnya' => ['doctor-in', [true, false, true]],
    'asisten cabangnya (Active)' => ['assistant-in', [true, false, true]],
    'dokter cabang lain' => ['doctor-out', [false, false, false]],
    'dokter pasangan nonaktif di cabangnya' => ['doctor-inactive-pair', [false, false, false]],
    'asisten assignment belum aktif' => ['assistant-pending', [false, false, false]],
    'asisten cabang lain' => ['assistant-out', [false, false, false]],
    'pasien' => ['patient', [false, false, false]],
    'Admin lain di cabang yang sama' => ['admin-same-branch', [false, false, false]],
    'Superadmin lain' => ['superadmin', [false, false, false]],
    'Superadmin utama' => ['primary', [false, false, false]],
    'diri sendiri' => ['self', [false, false, false]],
]);

it('D-242 (3c), D-244 (2): matriks Admin ber-cabang — resetPassword (R), updateAccess (A), updateStatus (S), changePhone ditolak untuk semua', function (string $targetKey, array $expected) {
    $clinic = Clinic::factory()->create();
    $a = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $b = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $actor = User::factory()->withCurrentConsent()->adminOf($a)->create();
    $doctorIn = fn (Branch $branch, bool $active = true): User => tap(Doctor::factory()->create(), fn ($doctor) => DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => $active]))->user;
    $assistantIn = fn (Branch $branch, string $status): User => tap(User::factory()->create(), fn (User $assistant) => DoctorAssistantAssignment::factory()->create(['branch_id' => $branch->id, 'assistant_user_id' => $assistant->id, 'status' => $status]));
    $target = match ($targetKey) {
        'doctor-in' => $doctorIn($a), 'doctor-out' => $doctorIn($b), 'doctor-inactive-pair' => $doctorIn($a, false),
        'assistant-in' => $assistantIn($a, 'active'), 'assistant-pending' => $assistantIn($a, 'pending_configuration'), 'assistant-out' => $assistantIn($b, 'active'),
        'patient' => uarUser(['patient']), 'admin-same-branch' => User::factory()->adminOf($a)->create(), 'superadmin' => uarUser(['superadmin']),
        'primary' => User::factory()->primarySuperadmin()->create(), 'self' => $actor,
    };

    expect([uarAllows($actor, 'resetPassword', $target), uarAllows($actor, 'updateAccess', $target), uarAllows($actor, 'updateStatus', $target)])->toBe($expected)
        ->and(uarAllows($actor, 'changePhone', $target))->toBeFalse();
})->with('matriks aksi Admin ber-cabang (D-242 3c)');

it('D-220 (1): dua akun utama saling terkunci (local: command lebih dulu lalu seeder demo)', function () {
    $first = uarActor('primary');
    $second = User::factory()->primarySuperadmin()->create();

    foreach (['resetPassword', 'updateAccess', 'updateStatus'] as $ability) {
        expect(uarAllows($first, $ability, $second))->toBeFalse()->and(uarAllows($second, $ability, $first))->toBeFalse();
    }
});

it('D-220 (1): penanda tidak bisa dimasukkan lewat mass assignment dan bawaannya false', function () {
    $user = User::query()->create(['name' => 'Uji', 'phone' => '6281200000001', 'password' => 'x', 'is_primary_superadmin' => true]);

    expect($user->refresh()->is_primary_superadmin)->toBeFalse()
        ->and(uarUser(['superadmin'])->refresh()->is_primary_superadmin)->toBeFalse()
        ->and(User::factory()->primarySuperadmin()->create()->refresh()->is_primary_superadmin)->toBeTrue();
});

// ---------------------------------------------------------------- route HTTP

function uarSend(User $actor, string $action, User $target): TestResponse
{
    $test = test()->actingAs($actor);

    return match ($action) {
        'reset' => $test->postJson(route('admin.users.password-reset.store', $target), UAR_BODY),
        'access' => $test->putJson(route('admin.users.access.update', $target), ['roles' => ['assistant'], 'permissions' => []]),
        'status' => $test->patchJson(route('admin.users.status.update', $target), ['account_status' => 'inactive']),
    };
}

function uarAssertUntouched(User $target): void
{
    $fresh = User::query()->findOrFail($target->id);
    expect($fresh->account_status)->toBe(AccountStatus::Active)->and($fresh->getRoleNames()->sort()->values()->all())
        ->toBe($target->getRoleNames()->sort()->values()->all());
    test()->assertDatabaseCount('manual_password_resets', 0);
    test()->assertDatabaseCount('activity_log', 0);
    test()->assertDatabaseCount('notifications', 0);
}

it('D-220 (1), TC-36: route admin/users menolak 403 tanpa tulis — Superadmin lain atau Admin terhadap Superadmin utama, Admin terhadap Superadmin lain', function (string $action, string $actorKey, string $targetKey) {
    $actor = uarActor($actorKey);
    $target = uarTarget($targetKey, $actor);

    uarSend($actor, $action, $target)->assertForbidden();

    uarAssertUntouched($target);
})->with(function () {
    foreach (['reset', 'access', 'status'] as $action) {
        yield "$action: Superadmin lain → utama" => [$action, 'other', 'primary'];
        yield "$action: Admin → utama" => [$action, 'admin', 'primary'];
        yield "$action: Admin → Superadmin lain" => [$action, 'admin', 'superadmin'];
        yield "$action: pemegang users.manage non-Admin → utama" => [$action, 'holder-doctor', 'primary'];
    }
});

it('D-220 (1), D-244 (3): Admin tanpa cabang ber-users.manage ditolak gerbang untuk reset password, nonaktifkan, dan ubah role (lingkup cabang menyusul T10.4-03)', function (string $targetRole) {
    $admin = uarActor('admin');
    $target = uarUser([$targetRole]);

    uarSend($admin, 'access', $target)->assertForbidden();
    uarSend($admin, 'reset', $target)->assertForbidden();
    uarSend($admin, 'status', $target)->assertForbidden();

    expect(User::query()->findOrFail($target->id)->account_status)->toBe(AccountStatus::Active)
        ->and(User::query()->findOrFail($target->id)->getRoleNames()->all())->toBe([$targetRole]);
})->with(['admin', 'assistant', 'patient']);

it('D-220 (1), D-221, D-439, D-555: pemegang users.manage tanpa role Superadmin atau Admin (pasien atau tanpa role) ditolak reset akun; tanpa kode dan notifikasi', function (string $actorKey) {
    $actor = uarActor($actorKey);
    $target = uarUser(['patient']);

    uarSend($actor, 'reset', $target)->assertForbidden();

    expect($target->notifications()->count())->toBe(0);
    test()->assertDatabaseCount('manual_password_resets', 0);
})->with(['holder-patient', 'holder-norole']);

it('D-220 (1): Superadmin utama boleh R, A, S terhadap Superadmin lain; Superadmin lain terhadap Superadmin lain juga', function (string $actorKey) {
    $actor = uarActor($actorKey);
    $target = uarUser(['superadmin']);

    uarSend($actor, 'reset', $target)->assertCreated();
    uarSend($actor, 'access', $target)->assertRedirect();
    expect(User::query()->findOrFail($target->id)->hasRole('superadmin'))->toBeFalse();
    $target->assignRole('superadmin');
    uarSend($actor, 'status', $target)->assertRedirect();
    expect(User::query()->findOrFail($target->id)->account_status)->toBe(AccountStatus::Inactive);
})->with(['primary', 'other']);

it('D-220 (1), D-213: role superadmin Superadmin utama tidak bisa dicabut — Superadmin lain yang mencoba 403, role tetap', function () {
    $other = uarActor('other');
    $primary = User::factory()->primarySuperadmin()->create();

    uarSend($other, 'access', $primary)->assertForbidden();

    expect(User::query()->findOrFail($primary->id)->hasRole('superadmin'))->toBeTrue();
});

// ---------------------------------------------------------------- route halaman pasien petugas (D-204 butir 2 digantikan)

function uarPatientOf(?User $owner, User $creator): Patient
{
    return Patient::factory()->create([
        'account_user_id' => $owner?->id, 'relationship_to_account' => $owner === null ? null : 'self', 'created_by_user_id' => $creator->id,
    ]);
}

function uarStaffReset(User $actor, Patient $patient): TestResponse
{
    return test()->actingAs($actor)->postJson(route('staff.patients.password-reset.store', $patient), UAR_BODY);
}

it('D-220 (1), D-204: reset lewat halaman pasien — pemilik akun Superadmin utama 403 untuk Superadmin lain, Admin, dan pemegang users.manage lain', function (string $actorKey) {
    $actor = uarActor($actorKey);
    $actor->givePermissionTo('patients.manage');
    $owner = User::factory()->primarySuperadmin()->create();

    uarStaffReset($actor, uarPatientOf($owner, $actor))->assertForbidden();

    test()->assertDatabaseCount('manual_password_resets', 0);
    test()->assertDatabaseCount('activity_log', 0);
})->with(['other', 'admin', 'holder-doctor']);

it('D-220 (1): reset lewat halaman pasien — Superadmin lain boleh untuk pemilik Superadmin lain dan staf; Admin hanya untuk pemilik non-Superadmin', function () {
    $other = uarActor('other');
    $admin = uarActor('admin');
    $admin->givePermissionTo('patients.manage');

    uarStaffReset($other, uarPatientOf(uarUser(['superadmin']), $other))->assertCreated();
    uarStaffReset($other, uarPatientOf(uarUser(['doctor']), $other))->assertCreated();
    // D-244 (3): Admin tanpa cabang ditolak gerbang untuk semua pemilik akun.
    foreach (['doctor', 'admin', 'patient', 'superadmin'] as $ownerRole) {
        uarStaffReset($admin, uarPatientOf(uarUser([$ownerRole]), $admin))->assertForbidden();
    }
});

it('D-220 (1), D-24: dokter dan asisten (tanpa users.manage) tetap 403 untuk pemilik akun staf lewat halaman pasien, pemilik pasien murni tetap boleh', function (string $actorKey) {
    $actor = uarActor($actorKey);
    $actor->givePermissionTo('patients.manage');

    foreach (['doctor', 'assistant', 'admin', 'superadmin'] as $role) {
        uarStaffReset($actor, uarPatientOf(uarUser([$role]), $actor))->assertForbidden();
    }
    uarStaffReset($actor, uarPatientOf(uarUser(['patient']), $actor))->assertCreated();
})->with(['plain-doctor']);

// ---------------------------------------------------------------- flag per baris

it('D-220 (1), D-289: AdminUserResource memuat can_reset_password setelah can_update_status, sesuai matriks, untuk baris diri sendiri, utama, Superadmin lain, dan non-Superadmin', function () {
    $other = uarActor('other');
    $primary = User::factory()->withCurrentConsent()->primarySuperadmin()->create();
    $second = uarUser(['superadmin']);
    $patient = uarUser(['patient']);
    $rows = fn (User $actor): array => collect(test()->actingAs($actor)->get('/admin/users')->assertOk()->inertiaProps('users.data'))
        ->mapWithKeys(fn (array $row): array => [$row['id'] => [$row['can_update_access'], $row['can_update_status'], $row['can_reset_password']]])->all();

    expect($rows($other))->toBe([
        $other->id => [false, false, false], $primary->id => [false, false, false],
        $second->id => [true, true, true], $patient->id => [true, true, true],
    ]);
    expect($rows($primary))->toBe([
        $other->id => [true, true, true], $primary->id => [false, false, false],
        $second->id => [true, true, true], $patient->id => [true, true, true],
    ]);

    // D-244 (3): Admin tanpa cabang ditolak gerbang; daftar berbatas cabang menyusul T10.4-03.
    test()->actingAs(uarActor('admin'))->get('/admin/users')->assertForbidden();
});
