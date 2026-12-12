<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * AUTH-05; isi halaman domains/01-auth-account/ui.md §1 baris `security.edit` + teks D-67, galat di bawah field, fokus ke field galat, dan alert
 * warning terkunci (DL-57 b4, D-73) dibuktikan Vitest `settings/security.test.tsx`; pesan dan batas server dibuktikan Feature
 * `SecurityUpdateTest`. Halaman memakai RequirePassword kit (butir 3 D-67): test mengonfirmasi password lewat halaman kit lebih dulu.
 */
function securityPage()
{
    $user = User::factory()->withCurrentConsent()->create();
    test()->actingAs($user);

    return visit('/user/confirm-password')
        ->fill('password', 'password')
        ->press('@confirm-password-button')
        ->assertPathIsNot('/user/confirm-password')
        ->navigate('/settings/security');
}

it('domains/01-auth-account/tests.md §2, design/06-accessibility.md §Fokus keyboard, AUTH-05, DL-57 (b1): keyboard — tombol tampil password terjangkau Tab sebelum field berikutnya, Enter mengirim form dan toast sukses', function () {
    $page = securityPage()->assertNoJavaScriptErrors();

    $page->click('#current_password')
        ->keys('#current_password', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Tampilkan password')
        ->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.id', 'password');

    $page->click('#current_password')
        ->type('#current_password', 'password')
        ->click('#password')
        ->type('#password', 'password-baru-aman')
        ->click('#password_confirmation')
        ->type('#password_confirmation', 'password-baru-aman')
        ->keys('#password_confirmation', ['Enter'])
        ->assertPathIs('/settings/security')
        ->assertSee('Password Anda berhasil diubah.')
        ->assertNoJavaScriptErrors();
});

it('NFR-01, DL-57 (b4), D-73: keamanan — galat field dan alert warning terkunci tidak bergulir horizontal, satu h1, di 390/768/1440', function () {
    $page = securityPage();
    $key = md5('settings-password'.auth()->id());

    foreach ([390, 768, 1440] as $width) {
        // Setiap lebar mulai tanpa hitungan percobaan dari lebar sebelumnya.
        RateLimiter::clear($key);

        $page->resize($width, 900)->refresh()
            ->fill('current_password', 'salah-sekali-ya')
            ->fill('password', 'password-baru-aman')
            ->fill('password_confirmation', 'password-baru-aman')
            ->press('@update-password-button')
            ->assertSeeIn('#current_password-error', 'Password salah.')
            ->assertValue('#current_password', '')
            ->assertScript('document.querySelector("'.($width >= 1024 ? 'main h1' : '[data-test=\"app-top-bar\"] h1').'").textContent', 'Keamanan');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");

        // Limiter server dipakai bersama proses test (cache `array`): satu percobaan UI di atas sudah dihitung, lima hit lagi
        // membuat percobaan berikutnya yang ketujuh (batas config `settings_password_changes_per_minute` = 6).
        foreach (range(1, 5) as $hit) {
            RateLimiter::hit($key, 60);
        }

        $page->fill('current_password', 'salah-sekali-ya')
            ->fill('password', 'password-baru-aman')
            ->fill('password_confirmation', 'password-baru-aman')
            ->press('@update-password-button')
            ->assertSeeIn('[data-slot="alert"]', 'Terlalu banyak percobaan mengganti password. Coba lagi dalam')
            ->assertSeeIn('[data-slot="alert"]', 'detik.');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }

    RateLimiter::clear($key);
});
