<?php

use App\Http\Resources\UserResource;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/*
| Gerbang Admin tanpa cabang (MT-T10.1-02). Harapan dari D-244 butir 3 dan D-242 butir 1 / ACCESS-09:
| `Gate::before` menolak (tidak pernah mengizinkan) bila pengguna ber-role admin, bukan superadmin/doctor/assistant, dan tanpa
| baris admin_branches; prop `permissions` untuk akun itu kosong. Paket 7 izin dipasang langsung ke role agar gerbang teruji.
*/

const AWB_PACKAGE = [
    'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage',
    'queue.manage', 'reports.view', 'reports.export',
];

beforeEach(function () {
    Role::findByName('admin', 'web')->syncPermissions(AWB_PACKAGE);
});

function awbBranchless(): User
{
    return User::factory()->withCurrentConsent()->adminOf()->create();
}

dataset('rute staf Admin', ['staff.dashboard', 'staff.queue.show', 'staff.patients.index', 'staff.reports.index']);

it('D-244 (3), ACCESS-09: Admin tanpa cabang ditolak 403 di rute staf walau role punya izin', function (string $routeName) {
    $this->actingAs(awbBranchless())->get(route($routeName))->assertForbidden();
})->with('rute staf Admin');

it('D-244 (3): Admin tanpa cabang ditolak untuk semua kemampuan paket, tanpa bypass', function () {
    $admin = awbBranchless();

    foreach (AWB_PACKAGE as $permission) {
        expect($admin->can($permission))->toBeFalse($permission);
    }
    expect(Gate::forUser($admin)->allows('viewAnyForStaff', Patient::class))->toBeFalse();
});

it('D-244 (3): Admin tanpa cabang yang juga dokter, asisten, atau Superadmin tidak terpengaruh gerbang', function (string $other) {
    $user = $other === 'doctor'
        ? User::factory()->withCurrentConsent()->doctor()->create()
        : User::factory()->withCurrentConsent()->create();
    $user->assignRole('admin', $other);
    if ($other === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'assistant_user_id' => $user->id, 'doctor_id' => Doctor::factory()->create()->id,
            'branch_id' => Branch::factory()->create()->id, 'status' => 'active', 'configured_at' => now(),
        ]);
    }

    expect($user->can('appointments.manage'))->toBeTrue();
    $this->actingAs($user)->get(route('staff.dashboard'))->assertOk();
})->with(['doctor', 'assistant', 'superadmin']);

it('D-244 (3): Admin ber-cabang tidak ditolak oleh gerbang (lingkup praktik menyusul MT-T10.1-03)', function () {
    $admin = User::factory()->withCurrentConsent()->adminOf(Branch::factory()->create())->create();

    expect(Gate::forUser($admin)->allows('viewAnyForStaff', Patient::class))->toBeTrue()
        ->and($admin->can('appointments.manage'))->toBeTrue()
        ->and($admin->can('reports.view'))->toBeTrue();
    $this->actingAs($admin)->get(route('staff.dashboard'))->assertOk();
});

it('D-244 (3): gerbang tidak pernah memberi izin — Admin ber-cabang tetap tanpa izin di luar paket', function () {
    $admin = User::factory()->adminOf(Branch::factory()->create())->create();

    foreach (['users.manage', 'branches.manage', 'audit-log.view', 'whatsapp.manage', 'medical-records.view', 'medical-files.manage'] as $ability) {
        expect($admin->can($ability))->toBeFalse($ability);
    }
});

it('D-244 (3): halaman profil dan pengaturan keamanan tetap terbuka bagi Admin tanpa cabang', function () {
    $this->actingAs(awbBranchless())->get(route('profile.edit'))->assertOk();
});

it('D-244 (3): prop permissions kosong untuk Admin tanpa cabang, paket penuh untuk Admin ber-cabang', function () {
    $this->actingAs(awbBranchless())->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.permissions', [])->where('auth.user.roles', ['admin']));

    $admin = User::factory()->withCurrentConsent()->adminOf(Branch::factory()->create())->create();
    $this->actingAs($admin)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.permissions', fn ($permissions) => collect($permissions)->sort()->values()->all() === collect(AWB_PACKAGE)->sort()->values()->all()));
});

it('D-244 (3): prop permissions pengguna lain (dokter, pasien) tidak dikosongkan', function () {
    $doctor = User::factory()->withCurrentConsent()->doctor()->create()->assignRole('doctor');
    $this->actingAs($doctor)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.permissions', fn ($permissions) => count($permissions) > 0));
});

it('D-244 (3): status "punya cabang Admin" dihitung sekali per instance pengguna, bukan per pemeriksaan izin', function () {
    $admin = User::factory()->adminOf(Branch::factory()->create())->create()->fresh();
    $admin->hasRole('admin');
    $admin->getAllPermissions();

    DB::enableQueryLog();
    foreach (range(1, 6) as $_) {
        $admin->can('appointments.manage');
        $admin->can('reports.view');
    }
    $adminBranchQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'admin_branches'))->count();
    DB::disableQueryLog();

    expect($adminBranchQueries)->toBeLessThanOrEqual(1);
});

it('D-244 (3): akun tanpa role dan pasien tidak terpengaruh gerbang', function () {
    $patient = User::factory()->withCurrentConsent()->patientWithSelfProfile()->create();

    expect($patient->can('appointments.book-own'))->toBeTrue();
    $this->actingAs($patient)->get(route('profile.edit'))->assertOk();
});

it('D-244 (3): pengguna non-Admin (dokter, asisten, pasien, Superadmin) tidak memicu query admin_branches sama sekali', function (string $kind) {
    $user = match ($kind) {
        'doctor' => User::factory()->doctor()->create()->assignRole('doctor'),
        'assistant' => User::factory()->assistantOf(Doctor::factory()->create(), Branch::factory()->create())->create()->assignRole('assistant'),
        'patient' => User::factory()->patientWithSelfProfile()->create(),
        'superadmin' => User::factory()->create()->assignRole('superadmin'),
    };
    $user = $user->fresh();

    DB::enableQueryLog();
    $user->can('appointments.manage');
    $user->can('viewAnyForStaff', Patient::class);
    (new UserResource($user))->resolve();
    $queries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'admin_branches'))->count();
    DB::disableQueryLog();

    expect($queries)->toBe(0);
})->with(['doctor', 'assistant', 'patient', 'superadmin']);

it('D-244 (3): Admin tanpa cabang yang diberi izin pengelolaan langsung tetap ditolak di halaman admin', function (string $permission, string $url) {
    $admin = User::factory()->withCurrentConsent()->adminOf()->create();
    $admin->givePermissionTo($permission);

    $this->actingAs($admin->fresh())->get($url)->assertForbidden();
})->with([
    ['users.manage', '/admin/users'], ['branches.manage', '/admin/branches'], ['branches.manage', '/admin/doctors'],
    ['audit-log.view', '/admin/audit-log'], ['settings.manage', '/admin/settings'],
    ['consent-texts.manage', '/admin/consent-texts'], ['whatsapp.manage', '/admin/whatsapp'],
]);
