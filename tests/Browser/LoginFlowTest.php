<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;

/**
 * TC-06 (login HP, browser), AUTH-02, AUTH-03, AUTH-13, NFR-02;
 * isi halaman domains/01-auth-account/ui.md §1 baris `auth/login.tsx` + teks D-61; kontrak login domains/01-auth-account/backend.md §1 dan §3 (D-60).
 * Isi halaman, galat, dan alert dibuktikan Vitest `resources/js/pages/auth/login.test.tsx` + Feature `Auth/LoginTest` [D-402];
 * file ini hanya alur, tata letak terhitung, dan keyboard/fokus.
 */
it('TC-06, AUTH-02, AUTH-03: login dengan nomor HP berformat lokal dan password benar masuk ke dashboard', function () {
    User::factory()->withCurrentConsent()->create(['phone' => '6281234567890']);

    visit('/login')
        ->fill('phone', '0812 3456 7890')
        ->fill('password', 'password')
        ->press('@login-button')
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();
});

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard: login bisa diselesaikan dengan keyboard saja dan fokus berurutan', function () {
    User::factory()->withCurrentConsent()->create(['phone' => '6281234567890']);

    $page = visit('/login')->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'phone');

    // D-201: link "Lupa password?" di baris label Password berada di antara Nomor HP dan Password (urutan DOM = visual).
    $page->type('#phone', '0812 3456 7890')
        ->keys('#phone', ['Tab'])
        ->assertScript('document.activeElement.textContent.trim()', 'Lupa password?')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.id', 'password');

    // DL-57 (b1): tombol tampil/sembunyi password ada di urutan Tab, tepat setelah field Password.
    $page->type('#password', 'password')
        ->keys('#password', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Tampilkan password')
        ->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'login-button')
        ->keys('html > body', ['Enter'])
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();
});

it('NFR-01: halaman login dengan alert gagal tidak bergulir horizontal', function () {
    $lastActivityId = Activity::query()->max('id') ?? 0;
    $page = visit('/login');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->fill('phone', '0812 3456 7890')
            ->fill('password', 'sandi-yang-salah')
            ->press('@login-button')
            ->assertSeeIn('[role="alert"]', 'Nomor HP atau password salah.');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");

        // Reset limiter rute dan Fortify agar tiap lebar mulai dari percobaan pertama.
        $throttleKey = '6281234567890|'.request()->ip();
        RateLimiter::clear(md5('login'.$throttleKey));
        RateLimiter::clear($throttleKey);
        Activity::query()->where('id', '>', $lastActivityId)->delete();
    }
});

it('DL-57 (b1), design/04-components/01-buttons-forms.md §7: tombol tampil password bisa ditekan lewat keyboard, membuka isi password, dan fokusnya terlihat (cincin fokus, bukan outline dimatikan tanpa pengganti)', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    $page->type('#password', 'rahasia-banget')
        ->keys('#password', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Tampilkan password')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertAttribute('#password', 'type', 'text')
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Sembunyikan password');
});

it('DL-57 (b3): galat nomor HP tidak bergulir horizontal di 390/768/1440', function () {
    $page = visit('/login');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->fill('phone', 'abc')
            ->fill('password', 'sandi-apa-saja')
            ->press('@login-button')
            ->assertSeeIn('#phone-error', 'Nomor HP tidak valid.')
            // design/04-components/01-buttons-forms.md §5: setelah kirim gagal, fokus pindah ke field Nomor HP (dipindah dari test galat lama [D-402]).
            ->assertScript('document.activeElement.id', 'phone');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
