<?php

use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\RateLimiter;

/**
 * AUTH-05; isi halaman design/06 §6 baris `settings/security` + teks D-67; kontrak 03-system-design §2.2 (D-66).
 * Halaman memakai RequirePassword kit (butir 3 D-67): test mengonfirmasi password lewat halaman kit lebih dulu.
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

it('AUTH-05, design/06 §6: h1, tiga field password, tombol Simpan password', function () {
    securityPage()
        ->assertNoJavaScriptErrors()
        ->assertScript('document.querySelector("main h1").textContent', 'Keamanan')
        ->assertSee('Pengaturan akun')
        ->assertSee('Gunakan password yang panjang dan sulit ditebak.')
        ->assertSee('Password saat ini')
        ->assertSee('Password baru')
        ->assertSee('Ulangi password')
        ->assertAttribute('#current_password', 'autocomplete', 'current-password')
        ->assertAttribute('#password', 'autocomplete', 'new-password')
        ->assertAttribute('#password_confirmation', 'autocomplete', 'new-password')
        ->assertAttribute('#password', 'passwordrules', 'minlength: 8;')
        ->assertSeeIn('@update-password-button', 'Simpan password');
});

it('AUTH-05: password valid disimpan dengan toast sukses', function () {
    securityPage()
        ->fill('current_password', 'password')
        ->fill('password', 'password-baru-aman')
        ->fill('password_confirmation', 'password-baru-aman')
        ->press('@update-password-button')
        ->assertPathIs('/settings/security')
        ->assertSee('Password Anda berhasil diubah.')
        ->assertNoJavaScriptErrors();
});

it('AUTH-05: password saat ini salah menampilkan error di bawah field dan fokus pindah ke sana', function () {
    $page = securityPage()
        ->fill('current_password', 'salah-sekali-ya')
        ->fill('password', 'password-baru-aman')
        ->fill('password_confirmation', 'password-baru-aman')
        ->press('@update-password-button')
        ->assertSeeIn('#current_password-error', 'Password salah.')
        ->assertAttribute('#current_password', 'aria-invalid', 'true')
        ->assertAttribute('#current_password', 'aria-describedby', 'current_password-error')
        ->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'current_password');
});

it('AUTH-05, D-62: password sementara ditolak dan konfirmasi berbeda memberi error di bawah field', function () {
    securityPage()
        ->fill('current_password', 'password')
        ->fill('password', TemporaryPassword::VALUE)
        ->fill('password_confirmation', TemporaryPassword::VALUE)
        ->press('@update-password-button')
        ->assertSeeIn('#password-error', 'Buat password baru yang berbeda dari password sementara.')
        ->assertAttribute('#password', 'aria-describedby', 'password-error')
        ->assertNoJavaScriptErrors();
});

it('08-testing §5A, design/07 §5: alur keyboard berurutan dan Enter mengirim form', function () {
    $page = securityPage()->assertNoJavaScriptErrors();

    $page->click('#current_password')
        ->type('#current_password', 'password')
        ->click('#password')
        ->type('#password', 'password-baru-aman')
        ->click('#password_confirmation')
        ->type('#password_confirmation', 'password-baru-aman')
        ->keys('#password_confirmation', ['Enter'])
        ->assertSee('Password Anda berhasil diubah.');
});

it('NFR-01: halaman keamanan dengan error tidak bergulir horizontal', function () {
    $page = securityPage();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()
            ->fill('current_password', 'salah-sekali-ya')
            ->fill('password', 'password-baru-aman')
            ->fill('password_confirmation', 'password-baru-aman')
            ->press('@update-password-button')
            ->assertSeeIn('#current_password-error', 'Password salah.')
            ->assertScript('document.querySelector("'.($width >= 1024 ? 'main h1' : '[data-test=\"app-top-bar\"] h1').'").textContent', 'Keamanan');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");

        // Setiap lebar mulai tanpa hitungan percobaan dari lebar sebelumnya.
        RateLimiter::clear(md5('settings-password'.auth()->id()));
    }
});

it('DL-57 (b4), D-73, design/04 §4: percobaan ketujuh menampilkan alert warning dengan sisa detik di atas field', function () {
    $page = securityPage()->assertNoJavaScriptErrors();

    foreach (range(1, 6) as $attempt) {
        $page->fill('current_password', 'salah-sekali-ya')
            ->fill('password', 'password-baru-aman')
            ->fill('password_confirmation', 'password-baru-aman')
            ->press('@update-password-button')
            ->assertSeeIn('#current_password-error', 'Password salah.')
            ->assertValue('#current_password', '');
    }

    $page->fill('current_password', 'salah-sekali-ya')
        ->fill('password', 'password-baru-aman')
        ->fill('password_confirmation', 'password-baru-aman')
        ->press('@update-password-button')
        ->assertSeeIn('[data-slot="alert"]', 'Terlalu banyak percobaan mengganti password. Coba lagi dalam')
        ->assertSeeIn('[data-slot="alert"]', 'detik.')
        ->assertPresent('[data-slot="alert"][role="status"]')
        ->assertMissing('[role="alert"]')
        ->assertMissing('#current_password-error')
        ->assertNoJavaScriptErrors();

    // Alert warning berada di atas field pertama (urutan visual = urutan DOM).
    expect($page->script(<<<'JS'
        () => {
            const alert = document.querySelector('[data-slot="alert"]');
            const field = document.getElementById('current_password');

            return Boolean(alert.compareDocumentPosition(field) & Node.DOCUMENT_POSITION_FOLLOWING);
        }
        JS))->toBeTrue();
});

it('DL-57 (b4): alert warning throttle tidak bergulir horizontal di 390/768/1440', function () {
    $page = securityPage();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh();

        foreach (range(1, 6) as $attempt) {
            $page->fill('current_password', 'salah-sekali-ya')
                ->fill('password', 'password-baru-aman')
                ->fill('password_confirmation', 'password-baru-aman')
                ->press('@update-password-button')
                ->assertSeeIn('#current_password-error', 'Password salah.')
                ->assertValue('#current_password', '');
        }

        $page->fill('current_password', 'salah-sekali-ya')
            ->fill('password', 'password-baru-aman')
            ->fill('password_confirmation', 'password-baru-aman')
            ->press('@update-password-button');

        $page->assertSeeIn('[data-slot="alert"]', 'Terlalu banyak percobaan mengganti password.');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");

        // Setiap lebar mulai tanpa hitungan percobaan dari lebar sebelumnya.
        RateLimiter::clear(md5('settings-password'.auth()->id()));
    }
});

it('DL-57 (b1), design/07 §5: tombol tampil password di tiap field terjangkau Tab sebelum field berikutnya', function () {
    $page = securityPage()->assertNoJavaScriptErrors();

    $page->click('#current_password')
        ->keys('#current_password', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Tampilkan password')
        ->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.id', 'password');
});
