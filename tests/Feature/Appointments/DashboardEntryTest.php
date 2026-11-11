<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/**
 * D-123, D-124: pintu `/dashboard` (route `dashboard`) mengalihkan user berizin appointments.manage ke
 * `staff.dashboard`; user lain tetap menerima halaman kit `dashboard` sampai patient/dashboard (T4.9-01).
 */
beforeEach(function () {
    $this->withoutVite();
});

it('D-123: dokter, asisten, dan superadmin berizin dialihkan ke staff.dashboard', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    if ($role === 'assistant') {
        // Asisten tanpa penugasan aktif dialihkan gerbang onboarding; beri satu penugasan aktif.
        $user = User::factory()->withCurrentConsent()->assistantOf(Doctor::factory()->create(), Branch::factory()->create())->create()->assignRole($role);
    }
    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('staff.dashboard'));
    expect(route('staff.dashboard', absolute: false))->toBe('/staff/dashboard');
})->with(['doctor', 'assistant', 'superadmin']);

it('D-123: pasien dan admin tanpa izin tetap menerima halaman kit dashboard', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard', false));
})->with(['patient', 'admin']);

it('D-123: pengalihan mengikuti izin, bukan nama role', function () {
    $user = User::factory()->withCurrentConsent()->create()->assignRole('doctor');
    Role::findByName('doctor')->revokePermissionTo('appointments.manage');
    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard', false));
});

it('D-123: tamu diarahkan ke login dan tujuan pengalihan tetap meminta izin', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->withCurrentConsent()->create())->get('/staff/dashboard')->assertForbidden();
});
