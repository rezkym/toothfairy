<?php

use App\Enums\AssignmentStatus;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * DL-57 (a), D-73, D-133, design/03-layout-navigation-sidebar.md §2.1: grup "Pasien" dengan item pasien-akun (Beranda pasien, Daftar, Keluarga) hanya untuk role
 * `patient` yang punya izin `appointments.book-own`. Sisi server dibuktikan di sini: izin yang dikirim ke menu untuk asisten dan
 * dokter tidak memuat `appointments.book-own`, jadi menu Keluarga/Daftar tidak muncul (tampilan menu per izin: Vitest
 * `app-sidebar.test.tsx`). Pindahan dari Browser `PatientSidebarTest` [D-402].
 */
it('DL-57 (a), D-133: asisten dan dokter tidak menerima izin appointments.book-own, jadi item pasien-akun (Keluarga, Daftar) tidak tampil', function (string $role) {
    $staff = User::factory()->withCurrentConsent()->create();
    $staff->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $staff->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }

    $this->actingAs($staff)->get(route('profile.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.roles', [$role])
            ->where('auth.user.permissions', fn ($permissions) => ! in_array('appointments.book-own', collect($permissions)->all(), true)));
})->with(['assistant', 'doctor']);
