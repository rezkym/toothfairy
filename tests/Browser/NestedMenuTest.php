<?php

use App\Models\User;

/**
 * Menu bersarang (D-262, melengkapi D-259) dan kerangka Pengaturan akun pasien (D-260): harapan dari
 * design/03-layout-navigation-sidebar.md §2.1 (menu bersarang), design/03-layout-navigation.md §3 (bottom nav) dan §3.1, serta design/06-accessibility.md §Fokus keyboard (keyboard, `aria-expanded`).
 */
const NESTED_SCHEDULES_TOGGLE = '[data-sidebar="sidebar"] [data-test="nav-practice-schedules-toggle"]';
const NESTED_SESSIONS = '[data-sidebar="sidebar"] [data-test="nav-practice-sessions"]';

function nestedVisit(string $path, User $user, int $width = 1440): mixed
{
    test()->actingAs($user);

    return visit($path)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function nestedDoctor(): User
{
    return User::factory()->doctor()->withCurrentConsent()->create();
}

it('D-262, D-114, design/06-accessibility.md §Fokus keyboard: anak menu tersembunyi sampai induk dibuka dengan keyboard, induk membawa aria-expanded dan tombol pembukanya bercincin fokus terlihat', function () {
    $page = nestedVisit('/staff/dashboard', nestedDoctor());

    $page->assertMissing(NESTED_SESSIONS)
        ->assertAttribute(NESTED_SCHEDULES_TOGGLE, 'aria-expanded', 'false')
        ->keys(NESTED_SCHEDULES_TOGGLE, 'Enter')
        ->assertAttribute(NESTED_SCHEDULES_TOGGLE, 'aria-expanded', 'true')
        ->assertPresent(NESTED_SESSIONS)
        ->assertScript('() => document.activeElement.dataset.test', 'nav-practice-schedules-toggle')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys(NESTED_SCHEDULES_TOGGLE, 'Enter')
        ->assertMissing(NESTED_SESSIONS);
});

// Klik anak menuju halamannya dan hanya anak aktif (D-262), judul grup dan isi sidebar dokter, serta kerangka petugas di ponsel (D-260)
// dibuktikan Vitest `app-sidebar-nested.test.tsx` dan `resolve-layout.test.tsx` [D-402].
it('D-262: sidebar diciutkan hanya menampilkan induk; anak disembunyikan', function () {
    $page = nestedVisit('/staff/sessions', nestedDoctor());

    $page->assertPresent(NESTED_SESSIONS)
        ->keys('[aria-label="Ciutkan menu"]', 'Enter')
        ->assertScript('() => document.querySelector(\''.NESTED_SESSIONS.'\').offsetParent === null', true)
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-practice-schedules"]', 'aria-label', 'Jadwal');
});

it('D-260: Pengaturan akun akun pasien di ponsel (390 dan 768) memakai kerangka pasien dengan bottom nav', function () {
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $page = null;

    foreach ([390, 768] as $width) {
        $page = $page === null
            ? nestedVisit('/settings/profile', $patient, $width)
            : $page->resize($width, 900)->navigate('/settings/profile')->assertNoJavaScriptErrors();

        $page->assertPresent('[data-test="patient-bottom-nav"]')
            ->assertPresent('[data-test="patient-top-bar"]')
            ->assertMissing('[aria-label="Buka menu"]');
    }
});

it('D-264 (Opsi 1b): menu avatar pasien di ponsel hanya berisi Keluar; di desktop tetap lengkap', function () {
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();

    $page = nestedVisit('/dashboard', $patient, 390)
        ->click('[data-test="user-menu-trigger"]')
        ->assertSeeIn('[role="menu"]', 'Keluar')
        ->assertDontSeeIn('[role="menu"]', 'Pengaturan akun');

    // Muat ulang di lebar desktop: menu tertutup lagi.
    // Desktop: menu avatar dibuka dengan keyboard (Enter di pemicu) dan fokus masuk ke dalam menu (design/06-accessibility.md §Fokus keyboard, D-114).
    $page->resize(1440, 900)->navigate('/dashboard')->assertNoJavaScriptErrors()
        ->keys('[data-test="user-menu-trigger"]', 'Enter')
        ->assertScript('() => document.activeElement.closest(\'[role="menu"]\') !== null', true)
        ->assertSeeIn('[role="menu"]', 'Pengaturan akun')
        ->assertSeeIn('[role="menu"]', 'Keluar');
});
