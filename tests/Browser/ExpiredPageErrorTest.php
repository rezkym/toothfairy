<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * MT-T11.10-02 (D-251 butir 2-3, D-245; design/03-layout-navigation.md §6 dan §8, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh): halaman 419 "Halaman kedaluwarsa" di 390/768/1440 untuk
 * tamu (PublicLayout) dan pengguna masuk (AppLayout). Logo publik dan judul tab memakai APP_NAME lewat shared prop `name` (D-278 (3)).
 */
beforeEach(function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/_uji/galat-419', fn () => abort(419));
});

it('D-251 butir 2-3: tamu — judul, isi, satu tombol "Kembali ke Beranda" ke login; logo publik memuat nama aplikasi baru; tanpa scroll horizontal', function () {
    $page = visit('/_uji/galat-419');

    // assertScript diulang otomatis sampai benar atau waktu habis; pemeriksaan gulir berlaku di tiap lebar 390/768/1440.
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertTitleContains('Halaman kedaluwarsa')
            ->assertScript('document.querySelector("main h1").textContent', 'Halaman kedaluwarsa')
            ->assertSee('Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi.')
            ->assertCount('[data-test="error-home-link"]', 1)
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    }

    $page->assertSee('Klinik Gigi Dr. Edrizal')->click('@error-home-link')->assertPathIs('/login');
});

it('D-251 butir 2: pengguna masuk — kerangka aplikasi, isi sama, "Kembali ke Beranda" ke beranda sesuai peran; tanpa scroll horizontal di 390/768/1440', function () {
    $this->actingAs(User::factory()->doctor()->withCurrentConsent()->create());

    $page = visit('/_uji/galat-419');

    // assertScript diulang otomatis sampai benar atau waktu habis; pemeriksaan gulir berlaku di tiap lebar 390/768/1440.
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertTitleContains('Halaman kedaluwarsa')
            ->assertSee('Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi.')
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    }

    $page->click('@error-home-link')->assertPathIs('/staff/dashboard');
});
