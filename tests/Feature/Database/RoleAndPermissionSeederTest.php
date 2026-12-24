<?php

use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    // Role/izin sudah di-seed sekali per proses (tests/TestCase.php). Kosongkan di dalam transaksi test
    // (DELETE, bukan TRUNCATE yang commit implisit) agar test ini tetap membuktikan seeder membuatnya dari kosong.
    DB::table('model_has_roles')->delete();
    DB::table('model_has_permissions')->delete();
    DB::table('role_has_permissions')->delete();
    DB::table('roles')->delete();
    DB::table('permissions')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('ACCESS-01, ACCESS-02: membuat role inti persis domains/02-access-organization/spec.md §6.2 dengan guard web tanpa akun', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    expect(Role::query()->orderBy('name')->pluck('name')->all())
        ->toBe(['admin', 'assistant', 'doctor', 'patient', 'superadmin'])
        ->and(Role::query()->pluck('guard_name')->unique()->all())->toBe(['web']);
    $this->assertDatabaseCount('users', 0);
});

it('ACCESS-01, DL-05: membuat permission persis domains/02-access-organization/spec.md §6.3 dengan guard web', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $this->assertEqualsCanonicalizing([
        'appointments.book-own',
        'appointments.manage',
        'patients.manage',
        'patients.move-account',
        'schedules.manage',
        'queue.manage',
        'medical-records.view',
        'medical-records.edit',
        'medical-records.request-change',
        'medical-files.manage',
        'assistants.manage',
        'reports.view',
        'reports.export',
        'users.manage',
        'branches.manage',
        'settings.manage',
        'consent-texts.manage',
        'audit-log.view',
        'whatsapp.manage',
    ], Permission::query()->pluck('name')->all());
    expect(Permission::query()->pluck('guard_name')->unique()->all())->toBe(['web']);
});

it('ACCESS-01, ACCESS-09, DL-05: memberi permission bawaan role persis matriks domains/02-access-organization/spec.md §6.3', function (string $roleName, array $permissionNames) {
    $this->seed(RoleAndPermissionSeeder::class);

    $role = Role::findByName($roleName, 'web');

    $this->assertEqualsCanonicalizing($permissionNames, $role->permissions()->pluck('name')->all());
})->with([
    'patient' => ['patient', ['appointments.book-own']],
    'assistant' => ['assistant', [
        'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage',
        'queue.manage', 'medical-records.view', 'medical-records.request-change',
        'medical-files.manage', 'reports.view', 'reports.export', 'audit-log.view', // MT-T11.8-01, D-250
    ]],
    'doctor' => ['doctor', [
        'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage',
        'queue.manage', 'medical-records.view', 'medical-records.edit', 'medical-files.manage',
        'assistants.manage', 'reports.view', 'reports.export', 'audit-log.view', // MT-T11.8-01, D-250
    ]],
    // D-242 (2), D-244 (2): paket operasional Admin; izin halaman pengelolaan menyusul di T10.4.
    'admin' => ['admin', [
        'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage',
        'queue.manage', 'reports.view', 'reports.export', 'branches.manage', 'audit-log.view', 'users.manage', // MT-T10.4-01/04/03, D-244 (2)
    ]],
    'superadmin' => ['superadmin', [
        'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage',
        'queue.manage', 'reports.view', 'reports.export', 'users.manage', 'branches.manage',
        'settings.manage', 'consent-texts.manage', 'audit-log.view', 'whatsapp.manage', 'medical-records.view',
    ]],
]);

it('ACCESS-02, domains/02-access-organization/spec.md §6.3: superadmin hanya mendapat hak baca medical-records, tanpa hak ubah atau ajukan perubahan', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $superadmin = Role::findByName('superadmin', 'web');

    expect($superadmin->hasPermissionTo('medical-records.view', 'web'))->toBeTrue();
    foreach (['medical-records.edit', 'medical-records.request-change', 'medical-files.manage'] as $permissionName) {
        expect($superadmin->hasPermissionTo($permissionName, 'web'))->toBeFalse();
    }
});

it('T1.3: dua kali seed tidak menggandakan role permission atau pemberian izin', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $roles = Role::query()->orderBy('id')->get(['id', 'name', 'guard_name'])->toArray();
    $permissions = Permission::query()->orderBy('id')->get(['id', 'name', 'guard_name'])->toArray();
    $assignments = DB::table('role_has_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->all();

    $this->seed(RoleAndPermissionSeeder::class);

    expect(Role::query()->orderBy('id')->get(['id', 'name', 'guard_name'])->toArray())->toBe($roles)
        ->and(Permission::query()->orderBy('id')->get(['id', 'name', 'guard_name'])->toArray())->toBe($permissions)
        ->and(DB::table('role_has_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->all())->toEqual($assignments);
    $this->assertDatabaseCount('roles', 5);
    $this->assertDatabaseCount('permissions', 19);
    $this->assertDatabaseCount('role_has_permissions', 48);
});

it('ACCESS-09: seed ulang mempertahankan permission admin yang sudah dikonfigurasi', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    // D-244 (2): reports.view kini bagian paket; pakai izin di luar paket untuk membuktikan izin manual dipertahankan.
    Role::findByName('admin', 'web')->givePermissionTo('whatsapp.manage');

    $this->seed(RoleAndPermissionSeeder::class);

    $this->assertEqualsCanonicalizing([
        'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage',
        'queue.manage', 'reports.view', 'reports.export', 'branches.manage', 'audit-log.view', 'users.manage', 'whatsapp.manage',
    ], Role::findByName('admin', 'web')->permissions()->pluck('name')->all());
});

it('domains/02-access-organization/data.md §1.8, 04-security-privacy.md §Otorisasi berlapis: seed memperbarui cache permission meskipun model events dinonaktifkan', function () {
    app(PermissionRegistrar::class)->getPermissions();

    Model::withoutEvents(fn () => $this->seed(RoleAndPermissionSeeder::class));

    expect(app(PermissionRegistrar::class)->getPermissions())->toHaveCount(19)
        ->and(Role::findByName('doctor', 'web')->hasPermissionTo('medical-records.edit', 'web'))->toBeTrue();
});
