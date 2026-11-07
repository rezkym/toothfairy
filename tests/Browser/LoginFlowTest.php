<?php

use App\Models\User;

/**
 * TC-06 (login HP, browser), AUTH-02, AUTH-03, AUTH-13, NFR-02;
 * isi halaman design/06 §1 baris `auth/login` + teks D-61; kontrak login 03-system-design §2.2 (D-60).
 */
it('TC-06, AUTH-02: halaman login berisi Nomor HP, Password, tombol Masuk, dan link Daftar tanpa Lupa password', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    $page->assertSeeIn('[data-test="auth-card"] h1', 'Masuk')
        ->assertSee('Masukkan nomor HP dan password Anda.')
        ->assertSee('Nomor HP')
        ->assertSee('Password')
        ->assertAttribute('#phone', 'inputmode', 'tel')
        ->assertAttribute('#phone', 'autocomplete', 'tel')
        ->assertAttribute('#password', 'autocomplete', 'current-password')
        ->assertSeeIn('@login-button', 'Masuk')
        ->assertSee('Belum punya akun?')
        ->assertSeeLink('Daftar')
        ->assertDontSee('Lupa password')
        ->assertDontSee('Ingat saya')
        ->assertMissing('input[name="remember"]')
        ->assertMissing('[role="alert"]')
        ->assertMissing('[data-slot="alert"]');
});

it('TC-06, AUTH-02, AUTH-03: login dengan nomor HP berformat lokal dan password benar masuk ke dashboard', function () {
    User::factory()->withCurrentConsent()->create(['phone' => '6281234567890']);

    visit('/login')
        ->fill('phone', '0812 3456 7890')
        ->fill('password', 'password')
        ->press('@login-button')
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();
});

it('AUTH-02, design/06: gagal login menampilkan alert danger netral di atas field', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = visit('/login')->assertNoJavaScriptErrors();

    $page->fill('phone', '0812 3456 7890')
        ->fill('password', 'sandi-yang-salah')
        ->press('@login-button')
        ->assertPathIs('/login')
        ->assertSeeIn('[role="alert"]', 'Nomor HP atau password salah.')
        ->assertCount('[role="alert"]', 1)
        ->assertNoJavaScriptErrors();

    // Alert berada di atas field Nomor HP (urutan visual = urutan DOM).
    expect($page->script(<<<'JS'
        () => {
            const alert = document.querySelector('[role="alert"]');
            const phone = document.getElementById('phone');

            return Boolean(alert.compareDocumentPosition(phone) & Node.DOCUMENT_POSITION_FOLLOWING);
        }
        JS))->toBeTrue();
});

it('AUTH-13, design/06: percobaan keenam menampilkan alert warning dengan sisa waktu', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    foreach (range(1, 5) as $attempt) {
        $page->fill('phone', '0812 3456 7890')
            ->fill('password', 'sandi-yang-salah')
            ->press('@login-button')
            ->assertSeeIn('[role="alert"]', 'Nomor HP atau password salah.');
    }

    $page->fill('phone', '0812 3456 7890')
        ->fill('password', 'sandi-yang-salah')
        ->press('@login-button')
        ->assertSeeIn('[data-slot="alert"]', 'Terlalu banyak percobaan masuk. Coba lagi dalam')
        ->assertSeeIn('[data-slot="alert"]', 'detik.')
        ->assertDontSee('Nomor HP atau password salah.')
        ->assertMissing('[role="alert"]')
        ->assertPresent('[data-slot="alert"][role="status"]')
        ->assertNoJavaScriptErrors();
});

it('08-testing §5A, design/07 §5: login bisa diselesaikan dengan keyboard saja dan fokus berurutan', function () {
    User::factory()->withCurrentConsent()->create(['phone' => '6281234567890']);

    $page = visit('/login')->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'phone');

    $page->type('#phone', '0812 3456 7890')
        ->keys('#phone', ['Tab'])
        ->assertScript('document.activeElement.id', 'password');

    $page->type('#password', 'password')
        ->keys('#password', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'login-button')
        ->keys('html > body', ['Enter'])
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();
});

it('NFR-01: halaman login dengan alert gagal tidak bergulir horizontal', function (int $width) {
    $page = visit('/login')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

    $page->fill('phone', '0812 3456 7890')
        ->fill('password', 'sandi-yang-salah')
        ->press('@login-button')
        ->assertSeeIn('[role="alert"]', 'Nomor HP atau password salah.');

    expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse();
})->with([390, 768, 1440]);
