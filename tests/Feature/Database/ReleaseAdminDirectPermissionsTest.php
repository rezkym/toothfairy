<?php

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/*
| Pembersihan sekali izin langsung akun ber-role admin (D-244 P8, D-242 butir 2): migration data yang melepas 13 izin non-klinis
| langsung dari akun ber-role admin, idempoten, tidak menyentuh akun lain, izin klinis, maupun izin milik role.
*/

function radMigration(): Migration
{
    return require database_path('migrations/2026_11_17_130000_release_direct_permissions_from_admin_accounts.php');
}

function radDirect(User $user): array
{
    return DB::table('model_has_permissions')->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
        ->where('model_id', $user->id)->orderBy('name')->pluck('name')->all();
}

it('D-244 P8: melepas izin non-klinis langsung dari akun admin, izin klinis dan role tidak tersentuh', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $admin->givePermissionTo(['reports.view', 'queue.manage', 'users.manage', 'whatsapp.manage', 'medical-records.view']);
    $roleCount = DB::table('role_has_permissions')->count();

    radMigration()->up();

    expect(radDirect($admin))->toBe(['medical-records.view'])
        ->and(DB::table('role_has_permissions')->count())->toBe($roleCount);
});

it('D-244 P8: akun non-Admin tidak disentuh (dokter, asisten, pasien, Superadmin, tanpa role)', function (?string $role) {
    $user = User::factory()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $user->givePermissionTo(['reports.view', 'queue.manage']);

    radMigration()->up();

    expect(radDirect($user))->toBe(['queue.manage', 'reports.view']);
})->with(['doctor', 'assistant', 'patient', 'superadmin', null]);

it('D-244 P8: idempoten — dijalankan dua kali tidak mengubah apa pun lagi dan tanpa audit', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $admin->givePermissionTo(['reports.view']);

    radMigration()->up();
    $after = DB::table('model_has_permissions')->get()->toArray();
    radMigration()->up();

    expect(DB::table('model_has_permissions')->get()->toArray() == $after)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-244 P8: cache izin dibersihkan sehingga izin langsung yang dilepas tidak lagi berlaku', function () {
    $admin = User::factory()->adminOf(Branch::factory()->create())->create();
    $admin->givePermissionTo('whatsapp.manage');
    expect(User::query()->findOrFail($admin->id)->can('whatsapp.manage'))->toBeTrue();

    radMigration()->up();

    expect(User::query()->findOrFail($admin->id)->getDirectPermissions())->toHaveCount(0);
    expect(Role::findByName('admin', 'web')->permissions()->count())->toBe(10); // + branches.manage (MT-T10.4-01), audit-log.view (MT-T10.4-04), users.manage (MT-T10.4-03)
});
