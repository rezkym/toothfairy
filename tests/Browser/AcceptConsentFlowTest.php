<?php

use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\User;

/**
 * AUTH-15, OPS-09, TC-53 (browser), NFR-01; isi halaman `auth/accept-consent` di domains/01-auth-account/ui.md §3
 * + teks D-65; kontrak domains/01-auth-account/backend.md §1 dan §3 (D-64).
 * Isi halaman (teks, tanggal, alert, tombol) dibuktikan Vitest `resources/js/pages/auth/accept-consent.test.tsx` + Feature
 * `Consents/ConsentTextVersionTest` [D-402]; file ini hanya alur, kerangka/tata letak terhitung, dan keyboard/fokus.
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

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard: alur keyboard — Space mencentang lalu Enter mengirim', function () {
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

it('NFR-01, domains/01-auth-account/ui.md §2, D-65: kerangka auth tanpa nav/menu pengguna, teks bergulir 16px, dan halaman tidak bergulir horizontal', function () {
    activeConsentText(['published_at' => '2026-11-07 09:00:00']);
    consentUser(previous: true);

    $page = visit('/consent');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        // Kerangka: h1 dari layout, hanya Keluar (tanpa nav, menu pengguna, atau tombol keluar sidebar).
        $page->assertSeeIn('[data-test="auth-card"] h1', 'Persetujuan data')
            ->assertMissing('[data-test="nav-logout"]')
            ->assertMissing('[data-test="user-menu-trigger"]')
            ->assertMissing('nav');

        // Wadah teks bergulir, lebar maks prose, 16px (domains/01-auth-account/ui.md §3).
        expect($page->script('() => { const el = document.querySelector(\'[data-test="consent-body"]\'); const s = getComputedStyle(el); return [s.overflowY, s.fontSize]; }'))
            ->toBe(['auto', '16px'], "lebar {$width}");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
