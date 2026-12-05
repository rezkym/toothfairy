<?php

use App\Models\User;

/**
 * DL-57 (b2), D-278 (3), design/07 §5 baris "Judul halaman 2.4.2": `<title>` = "{h1} · Klinik Gigi Dr. Edrizal".
 * Teks h1 dibaca dari layar, bukan disalin dari kode.
 */
const PAGE_TITLE_SUFFIX = 'Klinik Gigi Dr. Edrizal';

it('design/07 §5: judul tab login = "{h1} · Klinik Gigi Dr. Edrizal"', function () {
    $page = visit('/login')->resize(1440, 900)->refresh()->assertTitleContains('Masuk')->assertNoJavaScriptErrors();

    $h1 = $page->script('() => document.querySelector(\'[data-test="auth-card"] h1\').textContent.trim()');

    expect($h1)->toBe('Masuk')
        ->and($page->script('() => document.title'))->toBe($h1.' · '.PAGE_TITLE_SUFFIX);
});

// Profil dan anggota keluarga memakai satu pengguna pasien dan satu kunjungan (`navigate` memuat halaman kedua); judul diperiksa per halaman.
it('design/07 §5: judul tab profil dan anggota keluarga = "{h1} · Klinik Gigi Dr. Edrizal"', function () {
    test()->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create());

    $page = null;
    foreach (['/settings/profile' => 'Profil', '/family-members' => 'Anggota keluarga'] as $url => $title) {
        $page = ($page === null ? visit($url)->resize(1440, 900)->refresh() : $page->navigate($url))->assertTitleContains($title)->assertNoJavaScriptErrors();

        $h1 = $page->script('() => document.querySelector("main h1").textContent.trim()');

        expect($h1)->toBe($title, $url)
            ->and($page->script('() => document.title'))->toBe($h1.' · '.PAGE_TITLE_SUFFIX, $url);
    }
});
