<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Pembersihan sekali SEMUA izin langsung per akun (D-439, D-579; domains/02-access-organization/spec.md §4.1 butir 1, data.md §1 butir 9):
| migration data yang melepas setiap baris `model_has_permissions` milik `App\Models\User`, menulis satu catatan audit `update_user_access`
| per akun tanpa pelaku, idempoten, membersihkan cache izin, dan tidak menyentuh data lain.
*/

function radAllMigration(): Migration
{
    return require database_path('migrations/2026_12_13_120000_release_all_direct_permissions_from_accounts.php');
}

function radAllDirect(User $user): array
{
    return DB::table('model_has_permissions')->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
        ->where('model_id', $user->id)->orderBy('name')->pluck('name')->all();
}

it('D-439, D-579: melepas semua izin langsung semua akun, termasuk izin klinis dan akun tanpa role', function (?string $role) {
    $user = User::factory()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $user->givePermissionTo(['reports.view', 'queue.manage', 'medical-records.view']);

    radAllMigration()->up();

    expect(radAllDirect($user))->toBe([]);
})->with(['doctor', 'assistant', 'patient', 'superadmin', 'admin', null]);

it('D-579: tidak menyentuh role_has_permissions, model_has_roles, maupun izin milik role', function () {
    $user = User::factory()->adminOf(Branch::factory()->create())->create();
    $user->givePermissionTo('settings.manage');
    $roleLinks = DB::table('role_has_permissions')->get()->toArray();
    $userRoles = DB::table('model_has_roles')->get()->toArray();

    radAllMigration()->up();

    expect(DB::table('role_has_permissions')->get()->toArray() == $roleLinks)->toBeTrue()
        ->and(DB::table('model_has_roles')->get()->toArray() == $userRoles)->toBeTrue()
        ->and(Role::findByName('admin', 'web')->permissions()->count())->toBe(10);
});

it('D-579, 04-security-privacy §Audit: satu catatan update_user_access per akun yang dilepas, tanpa pelaku, nama izin urut abjad', function () {
    $first = User::factory()->create()->assignRole('doctor');
    $first->givePermissionTo(['reports.view', 'audit-log.view']);
    $second = User::factory()->create();
    $second->givePermissionTo('queue.manage');
    $untouched = User::factory()->create()->assignRole('patient');

    radAllMigration()->up();

    expect(Activity::query()->count())->toBe(2);
    $log = Activity::query()->where('subject_id', $first->id)->sole();
    expect($log->log_name)->toBe('access')
        ->and($log->description)->toBe('update_user_access')
        ->and($log->causer_id)->toBeNull()
        ->and($log->subject_type)->toBe((new User)->getMorphClass())
        ->and($log->properties['receiver_user_id'])->toBe($first->id)
        ->and($log->properties['before'])->toBe(['roles' => ['doctor'], 'permissions' => ['audit-log.view', 'reports.view']])
        ->and($log->properties['after'])->toBe(['roles' => ['doctor'], 'permissions' => []]);
    $none = Activity::query()->where('subject_id', $second->id)->sole();
    expect($none->properties['before'])->toBe(['roles' => [], 'permissions' => ['queue.manage']])
        ->and(Activity::query()->where('subject_id', $untouched->id)->exists())->toBeFalse();
});

it('D-579: isi audit tidak memuat nomor HP, kode, atau data klinis', function () {
    $user = User::factory()->create(['phone' => '628123450001']);
    $user->givePermissionTo('medical-records.view');

    radAllMigration()->up();

    $raw = (string) Activity::query()->sole()->getRawOriginal('properties').Activity::query()->sole()->description;
    expect($raw)->not->toContain('628123450001')->not->toContain($user->name);
});

it('D-579: idempoten, jalan kedua tidak menghapus apa pun dan tidak menulis audit lagi', function () {
    User::factory()->create()->givePermissionTo(['reports.view']);

    radAllMigration()->up();
    $links = DB::table('model_has_permissions')->get()->toArray();
    $logs = Activity::query()->count();
    radAllMigration()->up();

    expect(DB::table('model_has_permissions')->get()->toArray() == $links)->toBeTrue()
        ->and(Activity::query()->count())->toBe($logs)->toBe(1);
});

it('D-579: cache izin dibersihkan sehingga izin langsung yang dilepas tidak lagi berlaku', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('whatsapp.manage');
    expect(User::query()->findOrFail($user->id)->can('whatsapp.manage'))->toBeTrue();

    radAllMigration()->up();

    expect(User::query()->findOrFail($user->id)->can('whatsapp.manage'))->toBeFalse();
});

it('D-579: aman di database tanpa akun berizin langsung (tidak ada audit) dan down() tidak mengembalikan izin', function () {
    radAllMigration()->up();
    expect(Activity::query()->count())->toBe(0);

    $user = User::factory()->create();
    $user->givePermissionTo('reports.view');
    radAllMigration()->up();
    radAllMigration()->down();

    expect(radAllDirect($user))->toBe([]);
});

it('D-579, 10-reports-audit §4.2: catatan pelepasan punya tautan cabang dan praktik yang sama dengan update_user_access dari UI, tanpa pelaku', function () {
    $branch = Branch::factory()->create();
    $doctorUser = User::factory()->create()->assignRole('doctor');
    $doctor = Doctor::factory()->for($doctorUser)->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => true]);
    $assistant = User::factory()->assistantOf($doctor, $branch)->create()->assignRole('assistant');
    $admin = User::factory()->adminOf($branch)->create();
    $accounts = [$doctorUser, $assistant, $admin];
    foreach ($accounts as $account) {
        $account->givePermissionTo('reports.view');
    }

    // Pembanding: catatan yang ditulis aplikasi (bentuk sama dengan UpdateUserAccess) untuk akun yang sama, sebelum migration.
    $reference = [];
    foreach ($accounts as $account) {
        activity('access')->performedOn($account)->withProperties([
            'giver_user_id' => null, 'receiver_user_id' => $account->id, 'scope' => ['assignment_ids' => []],
            'before' => ['roles' => $account->getRoleNames()->all(), 'permissions' => ['reports.view']],
            'after' => ['roles' => $account->getRoleNames()->all(), 'permissions' => []],
        ])->log('update_user_access');
        $reference[$account->id] = Activity::query()->latest('id')->firstOrFail();
    }
    $linksOf = fn (Activity $log): array => [
        DB::table('activity_log_branches')->where('activity_log_id', $log->id)->pluck('branch_id')->sort()->values()->all(),
        DB::table('activity_log_practices')->where('activity_log_id', $log->id)->get(['doctor_id', 'branch_id'])->map(fn (object $row): array => [$row->doctor_id, $row->branch_id])->all(),
    ];

    radAllMigration()->up();

    foreach ($accounts as $account) {
        $released = Activity::query()->where('subject_id', $account->id)->where('id', '>', $reference[$account->id]->id)->sole();
        expect($released->causer_id)->toBeNull()
            ->and($linksOf($reference[$account->id])[0])->toBe([$branch->id])
            ->and($linksOf($released))->toBe($linksOf($reference[$account->id]));
    }
});

it('D-579: baris izin tanpa akun tetap dilepas dan dicatat satu update_user_access tanpa subjek dan tanpa pelaku', function () {
    $orphanId = (User::query()->max('id') ?? 0) + 1000;
    $permissionId = DB::table('permissions')->where('name', 'reports.view')->value('id');
    DB::table('model_has_permissions')->insert(['permission_id' => $permissionId, 'model_type' => 'App\\Models\\User', 'model_id' => $orphanId]);

    radAllMigration()->up();

    expect(DB::table('model_has_permissions')->where('model_id', $orphanId)->count())->toBe(0);
    $log = Activity::query()->sole();
    expect($log->log_name)->toBe('access')
        ->and($log->description)->toBe('update_user_access')
        ->and($log->subject_id)->toBeNull()
        ->and($log->causer_id)->toBeNull()
        ->and($log->properties['receiver_user_id'])->toBe($orphanId)
        ->and($log->properties['before']['permissions'])->toBe(['reports.view'])
        ->and($log->properties['after']['permissions'])->toBe([]);
});
