<?php

use App\Models\User;

/**
 * DL-57 (b2), design/07 §5 baris "Judul halaman 2.4.2": `<title>` = "{h1} · Poli Gigi Klinik Dr. Edrizal Anis".
 * Teks h1 dibaca dari layar, bukan disalin dari kode.
 */
const PAGE_TITLE_SUFFIX = 'Poli Gigi Klinik Dr. Edrizal Anis';

it('design/07 §5: judul tab login = "{h1} · Poli Gigi Klinik Dr. Edrizal Anis"', function () {
    $page = visit('/login')->resize(1440, 900)->refresh()->assertTitleContains('Masuk')->assertNoJavaScriptErrors();

    $h1 = $page->script('() => document.querySelector(\'[data-test="auth-card"] h1\').textContent.trim()');

    expect($h1)->toBe('Masuk')
        ->and($page->script('() => document.title'))->toBe($h1.' · '.PAGE_TITLE_SUFFIX);
});

it('design/07 §5: judul tab profil = "{h1} · Poli Gigi Klinik Dr. Edrizal Anis"', function () {
    test()->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/settings/profile')->resize(1440, 900)->refresh()->assertTitleContains('Profil')->assertNoJavaScriptErrors();

    $h1 = $page->script('() => document.querySelector("main h1").textContent.trim()');

    expect($h1)->toBe('Profil')
        ->and($page->script('() => document.title'))->toBe($h1.' · '.PAGE_TITLE_SUFFIX);
});

it('design/07 §5: judul tab anggota keluarga = "{h1} · Poli Gigi Klinik Dr. Edrizal Anis"', function () {
    test()->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create());

    $page = visit('/family-members')->resize(1440, 900)->refresh()->assertTitleContains('Anggota keluarga')->assertNoJavaScriptErrors();

    $h1 = $page->script('() => document.querySelector("main h1").textContent.trim()');

    expect($h1)->toBe('Anggota keluarga')
        ->and($page->script('() => document.title'))->toBe($h1.' · '.PAGE_TITLE_SUFFIX);
});
