<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/**
 * D-123, D-124: pintu `/dashboard` (route `dashboard`) mengalihkan user berizin appointments.manage ke
 * `staff.dashboard`; pasien (Gate `create` Appointment) menerima patient/dashboard [D-136]; admin tanpa izin tetap halaman kit `dashboard`.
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

it('D-123, D-244 (3), D-241 butir 1: admin tanpa cabang (paket izin ditolak gerbang) menerima halaman keterangan dashboard', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('admin');
    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')
            ->where('reason', 'no_branch')->where('title', 'Belum ada cabang')
            ->where('message', 'Akun Anda belum ditetapkan ke cabang. Hubungi Superadmin.'));
});

it('D-136: pasien menerima patient/dashboard', function () {
    $user = User::factory()->withCurrentConsent()->patientWithSelfProfile()->create();
    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('patient/dashboard'));
});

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

/**
 * MT-T10.6-01 (jalur M11, D-247; OQ-28, D-241 butir 1, D-242 butir 1, D-244 P1): halaman pertama setelah login untuk Admin dan
 * akun tanpa role. Role lain tidak berubah.
 */
it('OQ-28, D-242: Admin dengan cabang dialihkan ke staff.dashboard dan halaman itu terbuka (lingkup cabangnya)', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->adminOf($branch)->withCurrentConsent()->create();

    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('staff.dashboard'));
    $this->actingAs($user)->get('/staff/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/dashboard'));
});

it('OQ-28, D-241 butir 1: akun tanpa role menerima halaman keterangan "belum memiliki peran"', function () {
    $user = User::factory()->withCurrentConsent()->create();
    expect($user->roles)->toHaveCount(0);

    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')
            ->where('reason', 'no_role')->where('title', 'Belum ada peran')
            ->where('message', 'Akun Anda belum memiliki peran. Hubungi Superadmin.'));
});

it('D-123, OQ-28: akun berperan tetapi tanpa izin halaman (izin dicabut) menerima keterangan umum "belum memiliki akses"', function () {
    $user = User::factory()->withCurrentConsent()->create()->assignRole('doctor');
    Role::findByName('doctor')->revokePermissionTo('appointments.manage');

    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')
            ->where('reason', 'no_access')->where('title', 'Belum ada akses')
            ->where('message', 'Akun Anda belum memiliki akses ke halaman ini. Hubungi Superadmin.'));
});

it('D-136, D-123: role lain tidak berubah — pasien tetap beranda pasien; dokter/asisten/Superadmin tetap staff.dashboard (tanpa props keterangan)', function () {
    $patient = User::factory()->withCurrentConsent()->patientWithSelfProfile()->create();
    $this->actingAs($patient)->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('patient/dashboard')->missing('reason'));
    foreach (['doctor', 'superadmin'] as $role) {
        $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('staff.dashboard'));
    }
});

it('OQ-28: halaman keterangan hanya memuat reason, title, dan message (tanpa data lain) dan tidak membuka halaman lain', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('admin');

    $response = $this->actingAs($user)->get('/dashboard')->assertOk();
    $props = $response->viewData('page')['props'];

    expect(array_values(array_intersect(array_keys($props), ['reason', 'title', 'message', 'deliveries', 'appointments', 'patients'])))->toBe(['reason', 'title', 'message']);
    $this->actingAs($user)->get('/staff/dashboard')->assertForbidden();
});
