<?php

use App\Enums\AssignmentStatus;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

it('D-73: tamu menerima user null dan zona waktu klinik dari config', function () {
    config(['clinic.timezone' => 'Asia/Makassar']);

    $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.user', null)->where('clinicTimezone', 'Asia/Makassar'));
});

it('D-73: setiap role dikirim sebagai nama string tanpa objek atau pivot', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }

    $this->actingAs($user)->get(route('profile.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.roles', [$role]));
})->with(['patient', 'assistant', 'doctor', 'admin', 'superadmin']);

it('D-73: whitelist akun mempertahankan field lama tanpa kredensial atau atribut sisipan', function () {
    $user = User::factory()->withCurrentConsent()->create(['last_login_at' => now()]);
    $user->assignRole('patient');
    $user->setAttribute('internal_note', 'Tidak boleh dikirim');

    $this->actingAs($user)->get(route('profile.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', [
                'id' => $user->id, 'name' => $user->name, 'phone' => $user->phone,
                'must_change_password' => false, 'account_status' => 'active',
                'last_login_at' => $user->last_login_at->toISOString(),
                'created_at' => $user->created_at->toISOString(),
                'updated_at' => $user->updated_at->toISOString(),
                'roles' => ['patient'], 'permissions' => ['appointments.book-own'],
            ])->where('clinicTimezone', 'Asia/Jakarta'));
});

it('D-73: izin efektif menggabungkan izin langsung dan role tanpa duplikasi', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient')->givePermissionTo(['appointments.book-own', 'patients.manage']);

    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.permissions', fn ($permissions) => $permissions->sort()->values()->all()
            === ['appointments.book-own', 'patients.manage']));
});

it('D-73: role patient tanpa izin book-own tidak menerima izin menu Keluarga', function () {
    Role::findByName('patient')->revokePermissionTo('appointments.book-own');
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient');

    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.roles', ['patient'])->where('auth.user.permissions', []));
});

it('D-73: akun tanpa role menerima array kosong dan zona waktu config terbaru', function () {
    config(['clinic.timezone' => 'Asia/Makassar']);
    $user = User::factory()->withCurrentConsent()->create();

    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.roles', [])->where('auth.user.permissions', [])
        ->where('clinicTimezone', 'Asia/Makassar'));
});
