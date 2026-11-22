<?php

use App\Models\User;

/**
 * Menu bersarang (D-262, melengkapi D-259) dan kerangka Pengaturan akun pasien (D-260): harapan dari
 * design/03 §2.1 (menu bersarang), §3 (bottom nav), §3.1 dan design/07 §5 (keyboard, `aria-expanded`).
 */
const NESTED_SIDEBAR = '[data-sidebar="sidebar"]';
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

it('D-262: anak menu tersembunyi sampai induk dibuka dengan tombol atau keyboard, dan induk membawa aria-expanded', function () {
    $page = nestedVisit('/staff/dashboard', nestedDoctor());

    $page->assertMissing(NESTED_SESSIONS)
        ->assertAttribute(NESTED_SCHEDULES_TOGGLE, 'aria-expanded', 'false')
        ->keys(NESTED_SCHEDULES_TOGGLE, 'Enter')
        ->assertAttribute(NESTED_SCHEDULES_TOGGLE, 'aria-expanded', 'true')
        ->assertPresent(NESTED_SESSIONS)
        ->keys(NESTED_SCHEDULES_TOGGLE, 'Enter')
        ->assertMissing(NESTED_SESSIONS);
});

it('D-262: membuka anak membawa ke halamannya; hanya anak yang aktif dan induknya terbuka', function () {
    $page = nestedVisit('/staff/dashboard', nestedDoctor());

    $page->click(NESTED_SCHEDULES_TOGGLE)
        ->click(NESTED_SESSIONS)
        ->assertPathIs('/staff/sessions')
        ->assertAttribute(NESTED_SESSIONS, 'data-active', 'true')
        ->assertAttribute(NESTED_SCHEDULES_TOGGLE, 'aria-expanded', 'true')
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-practice-schedules"]', 'data-active', 'false');
});

it('D-262: sidebar diciutkan hanya menampilkan induk; anak disembunyikan', function () {
    $page = nestedVisit('/staff/sessions', nestedDoctor());

    $page->assertPresent(NESTED_SESSIONS)
        ->keys('[aria-label="Ciutkan menu"]', 'Enter')
        ->assertScript('() => document.querySelector(\''.NESTED_SESSIONS.'\').offsetParent === null', true)
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-practice-schedules"]', 'aria-label', 'Jadwal');
});

it('D-262: grup berisi satu item tanpa judul; tombol Pengaturan akun dan Keluar tidak ada di sidebar dokter', function () {
    $page = nestedVisit('/staff/dashboard', nestedDoctor());

    $page->assertSeeIn(NESTED_SIDEBAR, 'Hari ini')
        ->assertSeeIn(NESTED_SIDEBAR, 'Praktik')
        ->assertDontSeeIn(NESTED_SIDEBAR, 'Administrasi')
        ->assertDontSeeIn(NESTED_SIDEBAR, 'Dokter')
        ->assertDontSeeIn(NESTED_SIDEBAR, 'Pengaturan akun')
        ->assertDontSeeIn(NESTED_SIDEBAR, 'Keluar')
        ->assertMissing('[data-sidebar="footer"]');
});

it('D-260: Pengaturan akun akun pasien di ponsel memakai kerangka pasien dengan bottom nav', function (int $width) {
    $page = nestedVisit('/settings/profile', User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(), $width);

    $page->assertPresent('[data-test="patient-bottom-nav"]')
        ->assertPresent('[data-test="patient-top-bar"]')
        ->assertMissing('[aria-label="Buka menu"]');
})->with([390, 768]);

it('D-264 (Opsi 1b): menu avatar pasien di ponsel hanya berisi Keluar; di desktop tetap lengkap', function () {
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();

    nestedVisit('/dashboard', $patient, 390)
        ->click('[data-test="user-menu-trigger"]')
        ->assertSeeIn('[role="menu"]', 'Keluar')
        ->assertDontSeeIn('[role="menu"]', 'Pengaturan akun');

    nestedVisit('/dashboard', $patient, 1440)
        ->click('[data-test="user-menu-trigger"]')
        ->assertSeeIn('[role="menu"]', 'Pengaturan akun')
        ->assertSeeIn('[role="menu"]', 'Keluar');
});

it('D-260: Pengaturan akun petugas di ponsel tetap memakai kerangka petugas (sidebar, tanpa bottom nav)', function () {
    $page = nestedVisit('/settings/profile', nestedDoctor(), 390);

    $page->assertMissing('[data-test="patient-bottom-nav"]')
        ->assertPresent('[aria-label="Buka menu"]');
});

it('D-114, design/07 §5: tombol pembuka induk bercincin fokus terlihat saat dioperasikan dengan keyboard', function () {
    $page = nestedVisit('/staff/dashboard', nestedDoctor());

    $page->keys(NESTED_SCHEDULES_TOGGLE, 'Enter');

    expect($page->script('() => { const style = getComputedStyle(document.querySelector(\''.NESTED_SCHEDULES_TOGGLE.'\')); return [style.outlineStyle, style.outlineWidth]; }'))
        ->toBe(['solid', '2px']);
});
