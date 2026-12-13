<?php

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** D-581, D-584: ability `view-audit-log` = izin `audit-log.view` DAN salah satu role petugas (superadmin, admin, doctor, assistant). */
it('D-584: ability view-audit-log mengizinkan tiap role petugas yang berizin', function (string $role) {
    $user = $role === 'admin'
        ? User::factory()->adminOf(Branch::factory()->create())->create()
        : User::factory()->create()->assignRole($role);

    expect($user->can('audit-log.view'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view-audit-log'))->toBeTrue();
})->with(['superadmin', 'admin', 'doctor', 'assistant']);

it('D-584: ability view-audit-log menolak pemegang izin tanpa role petugas dan role petugas tanpa izin', function () {
    $permissionOnly = User::factory()->create();
    $permissionOnly->givePermissionTo('audit-log.view');
    $patient = User::factory()->create()->assignRole('patient');
    $patient->givePermissionTo('audit-log.view');
    $roleWithoutPermission = User::factory()->create()->assignRole('doctor');
    Role::findByName('doctor')->revokePermissionTo('audit-log.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Gate::forUser($permissionOnly)->allows('view-audit-log'))->toBeFalse()
        ->and(Gate::forUser($patient)->allows('view-audit-log'))->toBeFalse()
        ->and(Gate::forUser($roleWithoutPermission)->allows('view-audit-log'))->toBeFalse()
        ->and(Gate::forUser(User::factory()->create())->allows('view-audit-log'))->toBeFalse();
});
