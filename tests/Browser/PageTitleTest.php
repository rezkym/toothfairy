<?php

use App\Models\User;

/**
 * DL-57 (b2), D-278 (3), design/06-accessibility.md §Bahasa dan judul halaman baris "Judul halaman 2.4.2": `<title>` = "{h1} · Klinik Gigi Dr. Edrizal".
 * Teks h1 dibaca dari layar, bukan disalin dari kode.
 */
const PAGE_TITLE_SUFFIX = 'Klinik Gigi Dr. Edrizal';

it('design/06-accessibility.md §Bahasa dan judul halaman: judul tab login = "{h1} · Klinik Gigi Dr. Edrizal"', function () {
    $page = visit('/login')->resize(1440, 900)->refresh()->assertTitleContains('Masuk')->assertNoJavaScriptErrors();

    $h1 = $page->script('() => document.querySelector(\'[data-test="auth-card"] h1\').textContent.trim()');

    expect($h1)->toBe('Masuk')
        ->and($page->script('() => document.title'))->toBe($h1.' · '.PAGE_TITLE_SUFFIX);
});

// Profil dan anggota keluarga dalam satu test; aktor tiap halaman tetap seperti semula (profil: akun tanpa peran di kerangka petugas;
// anggota keluarga: akun pasien), jadi tiap halaman memakai `visit` baru. Judul diperiksa per halaman.
it('design/06-accessibility.md §Bahasa dan judul halaman: judul tab profil dan anggota keluarga = "{h1} · Klinik Gigi Dr. Edrizal"', function () {
    $actors = [
        '/settings/profile' => ['Profil', fn () => User::factory()->withCurrentConsent()->create()],
        '/family-members' => ['Anggota keluarga', fn () => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create()],
    ];

    foreach ($actors as $url => [$title, $makeActor]) {
        test()->actingAs($makeActor());

        $page = visit($url)->resize(1440, 900)->refresh()->assertTitleContains($title)->assertNoJavaScriptErrors();

        $h1 = $page->script('() => document.querySelector("main h1").textContent.trim()');

        expect($h1)->toBe($title, $url)
            ->and($page->script('() => document.title'))->toBe($h1.' · '.PAGE_TITLE_SUFFIX, $url);
    }
});
