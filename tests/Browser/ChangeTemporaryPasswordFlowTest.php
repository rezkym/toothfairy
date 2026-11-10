<?php

use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\RateLimiter;

/**
 * AUTH-07, TC-09 (browser), NFR-01; isi halaman design/06 §1 baris `auth/change-temporary-password`
 * + teks D-63; kontrak 03-system-design §2.2 (D-62).
 */
function temporaryAccountLoggedIn(): User
{
    $user = User::factory()->temporaryAccount()->create();
    test()->actingAs($user);

    return $user;
}

it('AUTH-07, design/06: halaman berisi h1, alert info, dua field password, tombol utama, dan hanya link Keluar', function () {
    temporaryAccountLoggedIn();

    $page = visit('/password/change-temporary')->assertNoJavaScriptErrors();

    $page->assertSeeIn('[data-test="auth-card"] h1', 'Buat password baru')
        ->assertSeeIn('[data-slot="alert"][role="status"]', 'Akun Anda memakai password sementara. Buat password baru untuk melanjutkan.')
        ->assertSee('Password baru')
        ->assertSee('Ulangi password')
        ->assertAttribute('#password', 'autocomplete', 'new-password')
        ->assertAttribute('#password_confirmation', 'autocomplete', 'new-password')
        ->assertAttribute('#password', 'passwordrules', 'minlength: 8;')
        ->assertSeeIn('@change-temporary-password-button', 'Simpan dan lanjutkan')
        ->assertSeeIn('@temporary-logout-button', 'Keluar')
        ->assertMissing('[data-test="nav-logout"]')
        ->assertMissing('[data-test="user-menu-trigger"]')
        ->assertMissing('nav')
        ->assertDontSee('Password saat ini');
});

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

    // Fokus pindah ke field error (design/04 §2.1).
    $page->assertScript('document.activeElement.id', 'password');
});

it('AUTH-07: konfirmasi tidak sama menampilkan error di bawah field konfirmasi atau password', function () {
    temporaryAccountLoggedIn();

    visit('/password/change-temporary')
        ->fill('password', 'password-baru-aman')
        ->fill('password_confirmation', 'password-lain-sekali')
        ->press('@change-temporary-password-button')
        ->assertPresent('#password-error')
        ->assertAttribute('#password', 'aria-describedby', 'password-error')
        ->assertNoJavaScriptErrors();
});

it('AUTH-07, D-62: percobaan keenam menampilkan alert warning dengan sisa waktu', function () {
    temporaryAccountLoggedIn();

    $page = visit('/password/change-temporary')->assertNoJavaScriptErrors();

    foreach (range(1, 5) as $attempt) {
        $page->fill('password', TemporaryPassword::VALUE)
            ->fill('password_confirmation', TemporaryPassword::VALUE)
            ->press('@change-temporary-password-button')
            ->assertSeeIn('#password-error', 'Buat password baru yang berbeda dari password sementara.');
    }

    $page->fill('password', TemporaryPassword::VALUE)
        ->fill('password_confirmation', TemporaryPassword::VALUE)
        ->press('@change-temporary-password-button')
        ->assertSeeIn('[data-slot="alert"][role="status"].border-warning-border', 'Terlalu banyak percobaan mengganti password. Coba lagi dalam')
        ->assertSeeIn('[data-slot="alert"].border-warning-border', 'detik.')
        ->assertNoJavaScriptErrors();
});

it('AUTH-07: link Keluar mengakhiri sesi dan kembali ke halaman utama/login', function () {
    temporaryAccountLoggedIn();

    visit('/password/change-temporary')
        ->press('@temporary-logout-button')
        ->assertPathIsNot('/password/change-temporary')
        ->assertNoJavaScriptErrors();

    $this->assertGuest();
});

it('08-testing §5A, design/07 §5: alur keyboard berurutan dan dapat disubmit dengan Enter', function () {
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

it('NFR-01: halaman dengan error tidak bergulir horizontal', function () {
    temporaryAccountLoggedIn();

    $page = visit('/password/change-temporary');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->fill('password', TemporaryPassword::VALUE)
            ->fill('password_confirmation', TemporaryPassword::VALUE)
            ->press('@change-temporary-password-button')
            ->assertSeeIn('#password-error', 'Buat password baru yang berbeda dari password sementara.');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");

        // Validasi gagal tetap memakai satu percobaan pada limiter.
        RateLimiter::clear(md5('temporary-password'.auth()->id()));
    }
});
