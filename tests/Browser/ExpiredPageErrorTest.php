<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * MT-T11.10-02 (D-251 butir 2-3, D-245; design/03 §6/§8, design/07 §5): halaman 419 "Halaman kedaluwarsa" di 390/768/1440 untuk
 * tamu (PublicLayout) dan pengguna masuk (AppLayout). Logo publik memakai APP_NAME (VITE_APP_NAME); judul tab memakai nama klinik tetap (DL-57, app.tsx).
 */
beforeEach(function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/_uji/galat-419', fn () => abort(419));
});

it('D-251 butir 2-3: tamu — judul, isi, satu tombol "Kembali ke Beranda" ke login; logo publik memuat nama aplikasi baru; tanpa scroll horizontal', function () {
    foreach ([390, 768, 1440] as $width) {
        $page = visit('/_uji/galat-419')->resize($width, 900)->assertNoJavaScriptErrors()
            ->assertTitleContains('Halaman kedaluwarsa')
            ->assertScript('document.querySelector("main h1").textContent', 'Halaman kedaluwarsa')
            ->assertSee('Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi.')
            ->assertCount('[data-test="error-home-link"]', 1)
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
        $page->screenshot(filename: "m11102-419-tamu-{$width}");
    }

    visit('/_uji/galat-419')->resize(1440, 900)->assertSee('Poli Gigi Dr. Edrizal')->click('@error-home-link')->assertPathIs('/login');
});

it('D-251 butir 2: pengguna masuk — kerangka aplikasi, isi sama, "Kembali ke Beranda" ke beranda sesuai peran; tanpa scroll horizontal di 390/768/1440', function () {
    $this->actingAs(User::factory()->doctor()->withCurrentConsent()->create());

    foreach ([390, 768, 1440] as $width) {
        $page = visit('/_uji/galat-419')->resize($width, 900)->assertNoJavaScriptErrors()
            ->assertTitleContains('Halaman kedaluwarsa')
            ->assertSee('Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi.')
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
        $page->screenshot(filename: "m11102-419-masuk-{$width}");
    }

    visit('/_uji/galat-419')->resize(1440, 900)->click('@error-home-link')->assertPathIs('/staff/dashboard');
});
