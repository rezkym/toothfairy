<?php

use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
| Paket izin role admin (MT-T10.1-02). Harapan dari D-242 butir 2 dan D-244 butir 2 ("urutan pemasangan"): pada microtask ini
| role admin: 7 izin operasional + branches.manage (T10.4-01) + audit-log.view (T10.4-04) + users.manage (T10.4-03).
*/

const ADMIN_PACKAGE = [
    'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage',
    'queue.manage', 'reports.view', 'reports.export',
];

beforeEach(function () {
    DB::table('model_has_roles')->delete();
    DB::table('model_has_permissions')->delete();
    DB::table('role_has_permissions')->delete();
    DB::table('roles')->delete();
    DB::table('permissions')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('D-242 (2), D-244 (2): role admin mendapat 7 izin operasional + branches.manage (MT-T10.4-01) + audit-log.view (MT-T10.4-04) + users.manage (MT-T10.4-03)', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $this->assertEqualsCanonicalizing([...ADMIN_PACKAGE, 'branches.manage', 'audit-log.view', 'users.manage'], Role::findByName('admin', 'web')->permissions()->pluck('name')->all());
});

it('D-244 (2): izin pengelolaan Superadmin dan izin klinis tidak dipasang ke role admin', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $admin = Role::findByName('admin', 'web');

    foreach (['settings.manage', 'consent-texts.manage', 'whatsapp.manage',
        'medical-records.view', 'medical-records.edit', 'medical-records.request-change', 'medical-files.manage',
        'assistants.manage', 'appointments.book-own'] as $permission) {
        expect($admin->hasPermissionTo($permission, 'web'))->toBeFalse($permission);
    }
});

it('D-244 (2): total izin tetap 19 dan seed dua kali idempoten', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $assignments = DB::table('role_has_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->all();

    $this->seed(RoleAndPermissionSeeder::class);

    expect(Permission::query()->count())->toBe(19)
        ->and(DB::table('role_has_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->all())->toEqual($assignments)
        ->and(DB::table('role_has_permissions')->count())->toBe(47);
});

it('ACCESS-09, D-244 (2): seed ulang mempertahankan izin manual di luar paket pada role admin', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Role::findByName('admin', 'web')->givePermissionTo('whatsapp.manage');

    $this->seed(RoleAndPermissionSeeder::class);

    $this->assertEqualsCanonicalizing([...ADMIN_PACKAGE, 'branches.manage', 'audit-log.view', 'users.manage', 'whatsapp.manage'], Role::findByName('admin', 'web')->permissions()->pluck('name')->all());
});
