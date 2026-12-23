<?php

use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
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
                'roles' => ['patient'], 'permissions' => ['appointments.book-own'], 'can_walk_in' => false,
            ])->where('clinicTimezone', 'Asia/Jakarta'));
});

it('D-73, D-439, D-555: izin dikirim hanya dari role, tanpa duplikasi; izin langsung yang tersisa tidak ikut', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient')->givePermissionTo(['appointments.book-own', 'patients.manage']);

    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.permissions', fn ($permissions) => $permissions->sort()->values()->all()
            === ['appointments.book-own']));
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

it('D-121: count persetujuan nol untuk tamu dan user tanpa izin', function () {
    Appointment::factory()->create();
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('pendingApprovalsCount', 0));
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient');
    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('pendingApprovalsCount', 0));
});

it('BOOK-17, D-121: count persetujuan dalam scope tersedia lintas halaman dan berubah setelah keputusan', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $staff->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $pending = Appointment::factory()->create(['appointment_session_id' => $session->id]);
    Appointment::factory()->create();
    $this->actingAs($staff)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('pendingApprovalsCount', 1));
    $this->post(route('staff.appointments.reject', $pending), ['whatsapp_send' => false, 'rejection_reason' => 'Pilih sesi lain'])->assertRedirect();
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('pendingApprovalsCount', 0));
});
