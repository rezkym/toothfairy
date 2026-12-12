<?php

use App\Models\User;

/**
 * DL-57 (a), D-73, design/03-layout-navigation-sidebar.md §2.1 (grup "Pasien (desktop)") dan design/03-layout-navigation.md §3.1: isi, urutan, dan item aktif grup sidebar "Pasien"
 * dibuktikan Vitest `app-sidebar.test.tsx` dan `app-sidebar-nested.test.tsx`; izin per role (asisten dan dokter tidak menerima
 * `appointments.book-own`) oleh `Feature/Ui/PatientMenuPermissionsTest` dan `SharedPropsTest` [D-402]. Browser hanya satu asap
 * navigasi menu pasien: klik menu Keluarga benar-benar membuka halamannya di sidebar desktop.
 */
const PATIENT_NAV_FAMILY = '[data-sidebar="sidebar"] [data-test="nav-family-members"]';

it('DL-57 (a): menu Keluarga di sidebar membuka halaman anggota keluarga', function () {
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    test()->actingAs($patient);

    visit('/settings/profile')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click(PATIENT_NAV_FAMILY)
        ->assertPathIs('/family-members')
        ->assertNoJavaScriptErrors();
});
