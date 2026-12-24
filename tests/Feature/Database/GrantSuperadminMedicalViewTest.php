<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
| Instalasi lama hanya menjalankan `migrate`, bukan seeder, jadi permission `medical-records.view` untuk role superadmin diberikan
| lewat migration data (domains/02-access-organization/spec.md §6.3): aman diulang, tidak berbuat apa-apa di database tanpa role,
| dan `down()` hanya melepas pasangan superadmin–`medical-records.view`.
*/

function grantSuperadminViewMigration(): Migration
{
    return require database_path('migrations/2026_12_24_300000_grant_medical_records_view_to_superadmin_role.php');
}

/** @return list<string> pasangan role:permission, urut */
function rolePermissionPairs(): array
{
    return DB::table('role_has_permissions')
        ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
        ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
        ->get(['roles.name as role', 'permissions.name as permission'])
        ->map(fn (object $row): string => $row->role.':'.$row->permission)
        ->sort()->values()->all();
}

beforeEach(function () {
    // Keadaan instalasi lama: role superadmin belum memegang permission ini.
    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');
    $this->before = rolePermissionPairs();
});

it('D-1010: instalasi lama mendapat medical-records.view pada role superadmin tanpa mengubah role lain', function () {
    grantSuperadminViewMigration()->up();

    expect(rolePermissionPairs())->toEqualCanonicalizing([...$this->before, 'superadmin:medical-records.view'])
        ->and(app(PermissionRegistrar::class)->getPermissions()->firstWhere('name', 'medical-records.view')->roles->pluck('name')->all())
        ->toContain('superadmin');
});

it('D-1010: migration aman diulang', function () {
    grantSuperadminViewMigration()->up();
    grantSuperadminViewMigration()->up();

    expect(rolePermissionPairs())->toEqualCanonicalizing([...$this->before, 'superadmin:medical-records.view']);
});

it('D-1010: down hanya melepas pasangan superadmin dan medical-records.view, lalu up memberikannya lagi', function () {
    grantSuperadminViewMigration()->up();
    grantSuperadminViewMigration()->down();
    expect(rolePermissionPairs())->toBe($this->before);

    grantSuperadminViewMigration()->up();
    expect(rolePermissionPairs())->toEqualCanonicalizing([...$this->before, 'superadmin:medical-records.view']);
});

it('D-1010: database tanpa role atau permission tidak menimbulkan galat dan tidak membuat data', function (string $missing) {
    $missing === 'role' ? Role::findByName('superadmin', 'web')->delete() : Permission::findByName('medical-records.view', 'web')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $roles = Role::query()->count();
    $permissions = Permission::query()->count();
    $pairs = rolePermissionPairs();

    grantSuperadminViewMigration()->up();
    grantSuperadminViewMigration()->down();

    expect(Role::query()->count())->toBe($roles)
        ->and(Permission::query()->count())->toBe($permissions)
        ->and(rolePermissionPairs())->toBe($pairs);
})->with(['role', 'permission']);
