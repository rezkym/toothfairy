<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;

/**
 * TC-06 (login HP, browser), AUTH-02, AUTH-03, AUTH-13, NFR-02;
 * isi halaman design/06 §1 baris `auth/login` + teks D-61; kontrak login 03-system-design §2.2 (D-60).
 */
it('TC-06, AUTH-02: halaman login berisi Nomor HP, Password, tombol Masuk, link Daftar, dan link Lupa password? (D-201)', function () {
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
        ->assertSeeLink('Lupa password?')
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

it('DL-57 (b1): tombol tampil password bisa ditekan lewat keyboard dan membuka isi password', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    $page->type('#password', 'rahasia-banget')
        ->keys('#password', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Tampilkan password')
        ->keys('html > body', ['Enter'])
        ->assertAttribute('#password', 'type', 'text')
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Sembunyikan password');
});

it('DL-57 (b1), design/04: fokus tombol tampil password terlihat (cincin fokus, bukan outline dimatikan tanpa pengganti)', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    $page->type('#password', 'rahasia-banget')->keys('#password', ['Tab']);

    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('DL-57 (b3), design/04 §2.1: nomor HP berformat tidak valid menampilkan galat di bawah field, bukan alert kredensial', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    $page->fill('phone', 'abc')
        ->fill('password', 'sandi-apa-saja')
        ->press('@login-button')
        ->assertPathIs('/login')
        ->assertSeeIn('#phone-error', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.')
        ->assertAttribute('#phone', 'aria-invalid', 'true')
        ->assertAttribute('#phone', 'aria-describedby', 'phone-error')
        ->assertMissing('[role="alert"]')
        ->assertMissing('[data-slot="alert"]')
        ->assertDontSee('Nomor HP atau password salah.')
        ->assertNoJavaScriptErrors();

    // Galat berada di bawah field Nomor HP; field Password tidak ikut ditandai salah.
    expect($page->script(<<<'JS'
        () => {
            const error = document.getElementById('phone-error');
            const phone = document.getElementById('phone');
            const password = document.getElementById('password');

            return {
                below: Boolean(phone.compareDocumentPosition(error) & Node.DOCUMENT_POSITION_FOLLOWING),
                beforePassword: Boolean(error.compareDocumentPosition(password) & Node.DOCUMENT_POSITION_FOLLOWING),
                passwordInvalid: password.getAttribute('aria-invalid'),
                focus: document.activeElement.id,
            };
        }
        JS))->toBe(['below' => true, 'beforePassword' => true, 'passwordInvalid' => null, 'focus' => 'phone']);
});

it('DL-57 (b3): galat nomor HP tidak bergulir horizontal di 390/768/1440', function () {
    $page = visit('/login');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->fill('phone', 'abc')
            ->fill('password', 'sandi-apa-saja')
            ->press('@login-button')
            ->assertSeeIn('#phone-error', 'Nomor HP tidak valid.');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
