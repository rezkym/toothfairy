<?php

use App\Models\User;

/**
 * BOOK-06; halaman `patient/dashboard` (Beranda) domains/04-booking/ui.md §2.2, design/03-layout-navigation.md §3, teks D-137. Isi halaman (judul, h1, sapaan,
 * baris keluarga berurutan, keadaan kosong, tombol utama, kartu Kontrol berikutnya) dibuktikan Vitest
 * `pages/patient/dashboard.test.tsx` dan menu Beranda di sidebar/bottom nav oleh `app-sidebar*.test.tsx` dan
 * `patient-bottom-nav.test.tsx` [D-402]; props oleh `Feature/Patients/PatientDashboardTest`. Di sini hanya yang butuh browser:
 * keyboard D-114. Ukuran 390/768/1440 (K1) ada di `ResponsiveLayoutTest`.
 */
const HOME_REGISTER = '[data-test="patient-home-register"]';

function homePage(int $width = 1440): mixed
{
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    test()->actingAs($owner);

    return visit('/dashboard')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('D-114, BOOK-06: keyboard saja — Tab sampai "Daftar ke dokter" dengan cincin fokus, Enter membuka halaman booking', function () {
    $page = homePage()->assertSeeIn(HOME_REGISTER, 'Daftar ke dokter');

    for ($presses = 0; $presses < 60; $presses++) {
        $page->keys('html > body', ['Tab']);
        if ($page->script('() => document.activeElement.dataset.test') === 'patient-home-register') {
            break;
        }
    }

    $page->assertScript('() => document.activeElement.dataset.test', 'patient-home-register')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter']);
    $page->assertPathIs('/booking');
});
