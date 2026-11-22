<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * DL-57 (a), D-73, design/03 §2.1 (grup "Pasien (desktop)") dan §3.1: grup sidebar desktop "Pasien"
 * hanya berisi tujuan yang halamannya sudah ada (Keluarga), tampil bila role `patient` DAN izin
 * `appointments.book-own` (03-system-design §2.2).
 */
const PATIENT_SIDEBAR = '[data-sidebar="sidebar"]';
const PATIENT_NAV_FAMILY = '[data-sidebar="sidebar"] [data-test="nav-family-members"]';

function sidebarVisit(string $path, User $user, int $width = 1440): mixed
{
    test()->actingAs($user);

    return visit($path)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('DL-57 (a): pasien di desktop melihat grup Pasien berisi hanya Keluarga, aktif di halamannya', function () {
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();

    sidebarVisit('/family-members', $patient)
        ->assertSeeIn(PATIENT_SIDEBAR, 'Pasien')
        ->assertSeeIn(PATIENT_NAV_FAMILY, 'Keluarga')
        ->assertCount(PATIENT_NAV_FAMILY, 1)
        ->assertAttribute(PATIENT_NAV_FAMILY, 'href', '/family-members')
        ->assertAttribute('[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-family-members')
        ->assertSeeIn(PATIENT_SIDEBAR, 'Beranda')
        // D-192 (a) [harapan lama "tanpa Riwayat" diubah atas izin D-192 g]: item "Riwayat" ke /visits.
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-patient-visits"]', 'href', '/visits')
        // D-190 (a) [harapan lama "tanpa Kontrol" diubah atas izin D-190 f]: item "Kontrol" ke /follow-ups.
        // D-262 [lama: Kontrol langsung tampil — diubah atas izin D-254 c]: Kontrol anak Riwayat, muncul setelah induk dibuka.
        ->assertMissing('[data-sidebar="sidebar"] [data-test="nav-patient-follow-ups"]')
        ->click('[data-sidebar="sidebar"] [data-test="nav-patient-visits-toggle"]')
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-patient-follow-ups"]', 'href', '/follow-ups');
});

it('DL-57 (a): menu Keluarga di sidebar membuka halaman anggota keluarga', function () {
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();

    sidebarVisit('/settings/profile', $patient)
        ->click(PATIENT_NAV_FAMILY)
        ->assertPathIs('/family-members')
        ->assertNoJavaScriptErrors();
});

it('DL-57 (a): pasien tanpa izin appointments.book-own tidak melihat grup Pasien', function () {
    Role::findByName('patient')->revokePermissionTo('appointments.book-own');
    $patient = User::factory()->withCurrentConsent()->create();
    $patient->assignRole('patient');

    sidebarVisit('/settings/profile', $patient)
        ->assertMissing(PATIENT_NAV_FAMILY)
        ->assertDontSeeIn(PATIENT_SIDEBAR, 'Keluarga');
});

// Petugas (dokter/asisten berizin patients.manage) boleh melihat grup "Pasien" berisi item staf "Pasien" [D-133 butir 14,
// design/03 §2.1]; yang tidak boleh tampil hanyalah item pasien-akun (Keluarga, Daftar) [DL-57 a].
it('DL-57 (a), D-133: asisten dan dokter tidak melihat item pasien-akun (Keluarga, Daftar)', function (string $role) {
    $staff = User::factory()->withCurrentConsent()->create();
    $staff->assignRole($role);

    sidebarVisit('/settings/profile', $staff)
        ->assertMissing(PATIENT_NAV_FAMILY)
        ->assertMissing('[data-sidebar="sidebar"] [data-test="nav-booking"]')
        ->assertDontSeeIn(PATIENT_SIDEBAR, 'Keluarga');
})->with(['assistant', 'doctor']);
