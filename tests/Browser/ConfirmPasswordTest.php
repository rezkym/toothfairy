<?php

use App\Models\User;

/**
 * AUTH-14; halaman kit `auth/confirm-password` berbahasa Indonesia sesuai design/05-ux-writing.md, kerangka auth (D-47),
 * teks D-69; kontrak domains/01-auth-account/backend.md §1 (D-68).
 * Isi halaman dan galat dibuktikan Vitest `pages/auth/confirm-password.test.tsx` + Feature `Auth/ConfirmPasswordMessageTest` [D-402];
 * file ini hanya kerangka/tata letak terhitung dan keyboard/fokus.
 */
function confirmPasswordPage()
{
    test()->actingAs(User::factory()->withCurrentConsent()->create());

    return visit('/user/confirm-password');
}

it('AUTH-14: kolom password langsung difokuskan', function () {
    confirmPasswordPage()->assertScript('document.activeElement.id', 'password');
});

it('06-testing-pola-browser.md §Keyboard saja: Enter di kolom password mengirim konfirmasi', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user);

    visit('/user/confirm-password')
        ->fill('password', 'password')
        ->keys('#password', ['Enter'])
        ->assertPathIsNot('/user/confirm-password')
        ->assertNoJavaScriptErrors();
});

it('NFR-01, D-47, D-69: kerangka auth dengan satu h1 dan halaman konfirmasi password tidak bergulir horizontal', function () {
    $page = confirmPasswordPage();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertPresent('[data-test="auth-shell"]')
            ->assertSeeIn('[data-test="auth-card"] h1', 'Konfirmasi password');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
