<?php

use App\Models\User;

/**
 * AUTH-14; halaman kit `auth/confirm-password` berbahasa Indonesia sesuai design/07, kerangka auth (D-47),
 * teks D-69; kontrak 03-system-design §2.2 (D-68).
 */
function confirmPasswordPage()
{
    test()->actingAs(User::factory()->withCurrentConsent()->create());

    return visit('/user/confirm-password');
}

it('AUTH-14, D-69: h1, deskripsi, label, tombol berbahasa Indonesia dalam kerangka auth', function () {
    confirmPasswordPage()
        ->assertNoJavaScriptErrors()
        ->assertTitleContains('Konfirmasi password')
        ->assertPresent('[data-test="auth-shell"]')
        ->assertSeeIn('[data-test="auth-card"] h1', 'Konfirmasi password')
        ->assertSee('Demi keamanan, masukkan password Anda sebelum melanjutkan.')
        ->assertSeeIn('label[for="password"]', 'Password')
        ->assertAttribute('#password', 'autocomplete', 'current-password')
        ->assertAttributeMissing('#password', 'placeholder')
        ->assertSeeIn('@confirm-password-button', 'Konfirmasi')
        ->assertDontSee('Confirm password')
        ->assertDontSee('secure area');
});

it('AUTH-14: kolom password langsung difokuskan', function () {
    confirmPasswordPage()->assertScript('document.activeElement.id', 'password');
});

it('AUTH-14, design/04 §2.1: password salah menampilkan galat di bawah field dengan aria-describedby', function () {
    confirmPasswordPage()
        ->fill('password', 'bukan-password-saya')
        ->press('@confirm-password-button')
        ->assertPathIs('/user/confirm-password')
        ->assertSeeIn('#password-error', 'Password salah.')
        ->assertAttribute('#password', 'aria-invalid', 'true')
        ->assertAttribute('#password', 'aria-describedby', 'password-error')
        ->assertDontSee('The provided password was incorrect.')
        ->assertNoJavaScriptErrors();
});

it('08-testing §5A: Enter di kolom password mengirim konfirmasi', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user);

    visit('/user/confirm-password')
        ->fill('password', 'password')
        ->keys('#password', ['Enter'])
        ->assertPathIsNot('/user/confirm-password')
        ->assertNoJavaScriptErrors();
});

it('NFR-01: halaman konfirmasi password tidak bergulir horizontal', function () {
    $page = confirmPasswordPage();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
