<?php

use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\User;

/**
 * AUTH-15, OPS-09, TC-53 (browser), NFR-01; isi halaman design/06 §1 baris `auth/accept-consent`
 * + teks D-65; kontrak 03-system-design §2.2 (D-64).
 */
function activeConsentText(array $attributes = []): ConsentText
{
    return ConsentText::factory()->create(array_merge([
        'version' => 2,
        'is_active' => true,
        'title' => 'Pemberitahuan Privasi Fiktif',
        'body' => "Isi **fiktif** pertama.\n\n1. Persetujuan data.\n2. Hak pasien.",
        'published_at' => null,
    ], $attributes));
}

function consentUser(bool $previous = false): User
{
    $user = User::factory()->create();
    if ($previous) {
        $old = ConsentText::factory()->create(['version' => 1, 'is_active' => false]);
        Consent::factory()->create(['user_id' => $user->id, 'consent_text_id' => $old->id]);
    }
    test()->actingAs($user);

    return $user;
}

it('AUTH-15, design/06, D-65: halaman berisi h1, judul teks, versi, teks bergulir, centang, tombol utama, dan hanya Keluar', function () {
    activeConsentText();
    consentUser();

    $page = visit('/consent')->assertNoJavaScriptErrors();

    $page->assertSeeIn('[data-test="auth-card"] h1', 'Persetujuan data')
        ->assertSeeIn('[data-test="consent-title"]', 'Pemberitahuan Privasi Fiktif')
        ->assertSeeIn('[data-test="consent-meta"]', 'Versi 2')
        ->assertSeeIn('[data-test="consent-body"]', 'Isi fiktif pertama.')
        ->assertSeeIn('[data-test="consent-body"]', 'Hak pasien.')
        ->assertSee('Saya telah membaca dan menyetujui')
        ->assertSeeIn('@accept-consent-button', 'Setuju dan lanjutkan')
        ->assertSeeIn('@consent-logout-button', 'Keluar')
        ->assertMissing('[data-test="nav-logout"]')
        ->assertMissing('[data-test="user-menu-trigger"]')
        ->assertMissing('nav')
        ->assertNoJavaScriptErrors();

    // Wadah teks bergulir, lebar maks prose, 16px (design/06 §1).
    expect($page->script('() => { const el = document.querySelector(\'[data-test="consent-body"]\'); const s = getComputedStyle(el); return [s.overflowY, s.fontSize]; }'))
        ->toBe(['auto', '16px']);
});

it('AUTH-15, D-65: tanggal berlaku tampil lengkap bila published_at ada, dan tidak tampil bila null', function () {
    activeConsentText(['published_at' => '2026-11-07 09:00:00']);
    consentUser();

    visit('/consent')
        ->assertSeeIn('[data-test="consent-meta"]', 'Versi 2 · Berlaku sejak Sabtu, 7 November 2026')
        ->assertNoJavaScriptErrors();
});

it('DL-57 (b5), D-73: tanggal berlaku memakai zona klinik dari config (shared prop), bukan literal di frontend', function () {
    config(['clinic.timezone' => 'Asia/Makassar']);
    activeConsentText(['published_at' => '2026-11-07 16:30:00']);
    consentUser();

    // 16:30 UTC = 23:30 WIB (Sabtu) tetapi 00:30 WITA (Minggu).
    visit('/consent')
        ->assertSeeIn('[data-test="consent-meta"]', 'Versi 2 · Berlaku sejak Minggu, 8 November 2026')
        ->assertNoJavaScriptErrors();
});

it('AUTH-15, design/06, D-65: published_at null tidak menampilkan baris tanggal berlaku', function () {
    activeConsentText();
    consentUser();

    visit('/consent')
        ->assertSeeIn('[data-test="consent-meta"]', 'Versi 2')
        ->assertDontSee('Berlaku sejak')
        ->assertNoJavaScriptErrors();
});

it('AUTH-15, D-65: persetujuan pertama tidak menampilkan alert versi baru', function () {
    activeConsentText(['published_at' => '2026-11-07 09:00:00']);
    consentUser();

    visit('/consent')
        ->assertMissing('[data-slot="alert"]')
        ->assertNoJavaScriptErrors();
});

it('TC-53, design/06, D-65: versi baru dengan tanggal menampilkan alert info bertanggal', function () {
    activeConsentText(['published_at' => '2026-11-07 09:00:00']);
    consentUser(previous: true);

    visit('/consent')
        ->assertSeeIn('[data-slot="alert"][role="status"]', 'Teks persetujuan diperbarui pada Sabtu, 7 November 2026.')
        ->assertNoJavaScriptErrors();
});

it('TC-53, D-65: versi baru tanpa tanggal menampilkan alert info tanpa mengarang tanggal', function () {
    activeConsentText();
    consentUser(previous: true);

    $page = visit('/consent')
        ->assertSeeIn('[data-slot="alert"][role="status"]', 'Teks persetujuan telah diperbarui.')
        ->assertNoJavaScriptErrors();

    $page->assertDontSee('diperbarui pada');
});

it('AUTH-15, D-65: tombol nonaktif sampai dicentang, dengan teks bantuan', function () {
    activeConsentText();
    consentUser();

    $page = visit('/consent')
        ->assertSee('Centang persetujuan di atas untuk melanjutkan.')
        ->assertAttribute('@accept-consent-button', 'disabled', '')
        ->click('#consent_accepted')
        ->assertDontSee('Centang persetujuan di atas untuk melanjutkan.')
        ->assertAttributeMissing('@accept-consent-button', 'disabled')
        ->assertNoJavaScriptErrors();

    expect($page->script('() => document.getElementById("consent_accepted").getAttribute("aria-checked")'))->toBe('true');
});

it('AUTH-15, OPS-09, TC-53: setuju mencatat persetujuan lalu menuju dashboard dengan toast sukses', function () {
    $text = activeConsentText();
    $user = consentUser();

    visit('/consent')
        ->click('#consent_accepted')
        ->press('@accept-consent-button')
        ->assertPathIs('/dashboard')
        ->assertSee('Persetujuan Anda berhasil disimpan.')
        ->assertNoJavaScriptErrors();

    expect(Consent::query()->where('user_id', $user->id)->where('consent_text_id', $text->id)->exists())->toBeTrue();
});

it('AUTH-15, D-64: versi basi menampilkan alert danger dan tidak mencatat persetujuan', function () {
    $old = activeConsentText();
    $user = consentUser();

    $page = visit('/consent')->assertNoJavaScriptErrors();

    // Admin menerbitkan versi baru saat pasien masih membaca halaman.
    $old->update(['is_active' => false]);
    activeConsentText(['version' => 3, 'title' => 'Versi Tiga Fiktif']);

    $page->click('#consent_accepted')
        ->press('@accept-consent-button')
        ->assertPathIs('/consent')
        ->assertSeeIn('[data-slot="alert"][role="alert"]', 'Teks persetujuan telah diperbarui. Muat ulang halaman dan baca versi terbaru.')
        ->assertNoJavaScriptErrors();

    expect(Consent::query()->where('user_id', $user->id)->count())->toBe(0);
});

it('AUTH-15, D-64: error centang dari server tampil di bawah centang dan fokus pindah ke centang', function () {
    activeConsentText();
    consentUser();

    $page = visit('/consent')->assertNoJavaScriptErrors();

    // Tombol nonaktif sampai dicentang; kirim paksa tanpa centang untuk menguji error server.
    $page->script('() => { document.querySelector(\'[data-test="accept-consent-button"]\').disabled = false; document.querySelector(\'[data-test="accept-consent-button"]\').form.requestSubmit(); }');

    $page->assertSeeIn('#consent_accepted-error', 'Persetujuan penyimpanan dan pemrosesan data wajib disetujui.')
        ->assertAttribute('#consent_accepted', 'aria-invalid', 'true')
        ->assertAttribute('#consent_accepted', 'aria-describedby', 'consent_accepted-error')
        ->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'consent_accepted');
});

it('AUTH-15: Keluar mengakhiri sesi', function () {
    activeConsentText();
    consentUser();

    visit('/consent')
        ->press('@consent-logout-button')
        ->assertPathIsNot('/consent')
        ->assertNoJavaScriptErrors();

    $this->assertGuest();
});

it('08-testing §5A, design/07 §5: alur keyboard — Space mencentang lalu Enter mengirim', function () {
    $text = activeConsentText();
    $user = consentUser();

    $page = visit('/consent')->assertNoJavaScriptErrors();

    $page->keys('#consent_accepted', ['Space'])
        ->assertScript('document.activeElement.id', 'consent_accepted')
        ->assertAttribute('#consent_accepted', 'aria-checked', 'true')
        ->keys('#consent_accepted', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'accept-consent-button')
        ->keys('@accept-consent-button', ['Enter']);

    $page->assertPathIs('/dashboard')->assertNoJavaScriptErrors();

    expect(Consent::query()->where('user_id', $user->id)->where('consent_text_id', $text->id)->exists())->toBeTrue();
});

it('NFR-01: halaman tidak bergulir horizontal', function () {
    activeConsentText(['published_at' => '2026-11-07 09:00:00']);
    consentUser(previous: true);

    $page = visit('/consent');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
