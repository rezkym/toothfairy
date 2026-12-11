<?php

use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\RateLimiter;

/**
 * AUTH-07, TC-09 (browser), NFR-01; isi halaman `auth/change-temporary-password` di domains/01-auth-account/ui.md §3
 * + teks D-63; kontrak domains/01-auth-account/backend.md §1 dan §3 (D-62).
 * Isi halaman, galat, dan alert dibuktikan Vitest `pages/auth/change-temporary-password.test.tsx` + Feature
 * `Auth/TemporaryPasswordGateTest` [D-402]; file ini hanya alur, kerangka/tata letak terhitung, dan keyboard/fokus.
 */
function temporaryAccountLoggedIn(): User
{
    $user = User::factory()->temporaryAccount()->create();
    test()->actingAs($user);

    return $user;
}

it('AUTH-07, TC-09: password baru yang valid disimpan lalu menuju dashboard dengan toast sukses', function () {
    $user = User::factory()->temporaryAccount()->withCurrentConsent()->create();
    $this->actingAs($user);

    visit('/password/change-temporary')
        ->fill('password', 'password-baru-aman')
        ->fill('password_confirmation', 'password-baru-aman')
        ->press('@change-temporary-password-button')
        ->assertPathIs('/dashboard')
        ->assertSee('Password Anda berhasil diubah.')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->must_change_password)->toBeFalse();
});

it('AUTH-07, D-62: password sama dengan password sementara ditolak dengan pesan di bawah field', function () {
    temporaryAccountLoggedIn();

    $page = visit('/password/change-temporary')
        ->fill('password', TemporaryPassword::VALUE)
        ->fill('password_confirmation', TemporaryPassword::VALUE)
        ->press('@change-temporary-password-button')
        ->assertPathIs('/password/change-temporary')
        ->assertSeeIn('#password-error', 'Buat password baru yang berbeda dari password sementara.')
        ->assertAttribute('#password', 'aria-invalid', 'true')
        ->assertAttribute('#password', 'aria-describedby', 'password-error')
        ->assertMissing('[data-slot="alert"][role="alert"]')
        ->assertNoJavaScriptErrors();

    // Fokus pindah ke field error (design/04-components/01-buttons-forms.md §5).
    $page->assertScript('document.activeElement.id', 'password');
});

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard: alur keyboard berurutan dan dapat disubmit dengan Enter', function () {
    $user = User::factory()->temporaryAccount()->withCurrentConsent()->create();
    $this->actingAs($user);

    $page = visit('/password/change-temporary')->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'password');

    $page->type('#password', 'password-baru-aman')
        ->keys('#password', ['Tab']);

    // Tab pertama dari field password jatuh ke tombol tampil/sembunyi; lanjut sampai konfirmasi.
    $page->assertScript('document.activeElement.type === "button" || document.activeElement.id === "password_confirmation"', true);
    $page->click('#password_confirmation')
        ->type('#password_confirmation', 'password-baru-aman')
        ->keys('#password_confirmation', ['Enter'])
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->must_change_password)->toBeFalse();
});

it('NFR-01, domains/01-auth-account/ui.md §2: kerangka auth tanpa nav/menu pengguna dan halaman dengan error tidak bergulir horizontal', function () {
    temporaryAccountLoggedIn();

    $page = visit('/password/change-temporary');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        // Kerangka: h1 dari layout, hanya tombol Keluar (tanpa nav, menu pengguna, atau tombol keluar sidebar).
        $page->assertSeeIn('[data-test="auth-card"] h1', 'Buat password baru')
            ->assertSeeIn('@temporary-logout-button', 'Keluar')
            ->assertMissing('[data-test="nav-logout"]')
            ->assertMissing('[data-test="user-menu-trigger"]')
            ->assertMissing('nav');

        $page->fill('password', TemporaryPassword::VALUE)
            ->fill('password_confirmation', TemporaryPassword::VALUE)
            ->press('@change-temporary-password-button')
            ->assertSeeIn('#password-error', 'Buat password baru yang berbeda dari password sementara.');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");

        // Validasi gagal tetap memakai satu percobaan pada limiter.
        RateLimiter::clear(md5('temporary-password'.auth()->id()));
    }
});
