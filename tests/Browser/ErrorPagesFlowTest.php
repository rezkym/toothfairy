<?php

use App\Models\User;

/**
 * MT-T11.5-01 (OQ-35; design/03-layout-navigation.md §8, design/06-accessibility.md §Fokus keyboard, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh): halaman galat di browser — teks, tombol "Kembali ke Beranda"
 * (tamu → login, pengguna login → beranda sesuai peran lewat rute masuk yang ada), fokus keyboard, tanpa scroll horizontal.
 * Teks dan props per status dibuktikan Feature `Errors/ErrorPagesTest` dan Vitest `errors/show.test.tsx`.
 */
beforeEach(function () {
    config(['app.debug' => false]);
});

it('OQ-35: tamu membuka alamat yang tidak ada — judul, kalimat, tombol; "Kembali ke Beranda" membawa ke login', function () {
    visit('/tidak-ada-halaman-ini')->resize(1440, 900)->assertNoJavaScriptErrors()
        ->assertTitleContains('Halaman tidak ditemukan')
        ->assertScript('document.querySelector("main h1").textContent', 'Halaman tidak ditemukan')
        ->assertSee('Halaman yang Anda cari tidak ada atau sudah dipindahkan.')
        ->assertSee('Kembali ke Beranda')
        ->click('@error-home-link')
        ->assertPathIs('/login');
});

it('OQ-35: dokter login membuka halaman yang tidak ada — "Kembali ke Beranda" membawa ke beranda sesuai perannya', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($staff);

    visit('/tidak-ada-halaman-ini')->resize(1440, 900)->assertNoJavaScriptErrors()
        ->assertSee('Halaman tidak ditemukan')
        ->click('@error-home-link')
        ->assertPathIs('/staff/dashboard');
});

it('OQ-35, design/06-accessibility.md §Fokus keyboard, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: fokus keyboard terlihat pada tombol, dan tanpa scroll horizontal di 390/768/1440', function () {
    $page = visit('/tidak-ada-halaman-ini');

    foreach ([390, 768, 1440] as $width) {
        // assertScript diulang otomatis sampai benar atau waktu habis; pemeriksaan gulir berlaku di tiap lebar 390/768/1440.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Kembali ke Beranda')
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    }

    $page->script('() => document.querySelector(\'[data-test="error-home-link"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});
