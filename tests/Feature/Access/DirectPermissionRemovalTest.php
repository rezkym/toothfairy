<?php

use App\Models\Branch;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Izin langsung per akun tidak ada (D-439; domains/02-access-organization/spec.md §4.1 butir 1, ACCESS-08, ACCESS-09, backend.md §2, §3.1, §5):
| sheet "Ubah role dan izin" hanya mengubah role dan cabang Admin; isian `permissions` yang tetap dikirim klien tidak membuat izin langsung.
*/

beforeEach(function () {
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->target = User::factory()->withCurrentConsent()->create()->assignRole('patient');
});

function dprDirect(User $user): array
{
    return User::query()->findOrFail($user->id)->getDirectPermissions()->pluck('name')->sort()->values()->all();
}

it('D-439, ACCESS-08: isian permissions yang dikirim klien tidak membuat izin langsung apa pun', function () {
    $this->actingAs($this->superadmin)->putJson(route('admin.users.access.update', $this->target), [
        'roles' => ['assistant'], 'permissions' => ['reports.view', 'queue.manage'],
    ])->assertRedirect();

    expect(User::query()->findOrFail($this->target->id)->getRoleNames()->sort()->values()->all())->toBe(['assistant', 'patient'])
        ->and(dprDirect($this->target))->toBe([]);
});

it('D-439, ACCESS-08: tanpa isian permissions sama sekali, request tetap sah (isian itu tidak ada lagi)', function () {
    $this->actingAs($this->superadmin)->putJson(route('admin.users.access.update', $this->target), ['roles' => ['assistant']])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(User::query()->findOrFail($this->target->id)->hasRole('assistant'))->toBeTrue();
});

it('D-439, ACCESS-09: Admin + cabang dengan permissions terkirim tidak ditolak 422 dan tidak mendapat izin langsung', function () {
    $branch = Branch::factory()->create();

    $this->actingAs($this->superadmin)->putJson(route('admin.users.access.update', $this->target), [
        'roles' => ['admin'], 'permissions' => ['reports.view'], 'branch_ids' => [$branch->id],
    ])->assertRedirect();

    expect(dprDirect($this->target))->toBe([])
        ->and(User::query()->findOrFail($this->target->id)->hasRole('admin'))->toBeTrue();
});

it('D-439: nama izin yang tidak dikenal di permissions juga diabaikan, bukan galat validasi', function () {
    $this->actingAs($this->superadmin)->putJson(route('admin.users.access.update', $this->target), [
        'roles' => ['assistant'], 'permissions' => ['bebas.apa-saja', 'medical-records.view'],
    ])->assertRedirect();

    expect(dprDirect($this->target))->toBe([]);
});

it('D-439, 04-security-privacy §Audit: audit update_user_access hanya memuat role (dan cabang Admin), tanpa bagian izin langsung', function () {
    $this->actingAs($this->superadmin)->putJson(route('admin.users.access.update', $this->target), [
        'roles' => ['assistant'], 'permissions' => ['reports.view'],
    ])->assertRedirect();

    $log = Activity::query()->where('description', 'update_user_access')->sole();
    expect($log->properties['before'])->toBe(['roles' => ['patient']])
        ->and($log->properties['after'])->toBe(['roles' => ['assistant', 'patient']]);
});

it('D-439, backend.md §5: props admin/users tanpa permission_options dan tanpa permissions per baris', function () {
    $this->target->assignRole('assistant');

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/users')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users', false)
            ->missing('permission_options')
            ->has('users.data', fn (Assert $rows) => $rows->each(fn (Assert $row) => $row->missing('permissions')->etc())));
});

it('D-439, D-73: auth.user.permissions hanya dari role; izin langsung yang tersisa tidak ikut', function () {
    $user = User::factory()->withCurrentConsent()->create()->assignRole('patient');
    $user->givePermissionTo(['patients.manage', 'reports.view']);

    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.permissions', ['appointments.book-own']));
});

it('D-439, D-244: Admin tanpa cabang tetap menerima izin kosong; Admin ber-cabang menerima paket role', function () {
    $none = User::factory()->withCurrentConsent()->adminOf()->create();
    $own = User::factory()->withCurrentConsent()->adminOf(Branch::factory()->create())->create();

    $this->actingAs($none)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('auth.user.permissions', []));
    $this->actingAs($own)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.permissions', fn ($permissions) => $permissions->contains('users.manage') && ! $permissions->contains('settings.manage')));
});
