<?php

use App\Jobs\SendPasswordResetOtp;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/**
 * AUTH-10, AUTH-11, OPS-08, PRD §5.7; isi halaman design/06 §1 baris `auth/forgot-password`, `auth/verify-otp`,
 * `auth/reset-password`; design/04 §2.1 (field, OTP satu input); design/07 §3 (nomor tersamar), §5 (fokus);
 * kontrak backend 03-system-design §2.2 (D-199, D-200); teks dan keputusan tampilan D-201.
 * Feature test kontrak (props/flash/status) sudah ada di tests/Feature/Otp/PasswordResetOtpTest.php dan tidak diulang
 * di sini (08 §3 D-111); file ini memeriksa tampilan, alur ujung-ke-ujung, dan keyboard/fokus.
 */
const FORGOT_FLOW_WA_URL = 'http://whatsapp.test:3001';

beforeEach(function () {
    config([
        'services.whatsapp.url' => FORGOT_FLOW_WA_URL,
        'services.whatsapp.secret' => 'rahasia-uji-browser-otp',
    ]);
    Http::preventStrayRequests();
    $this->whatsappConnection = 'connected';
    Http::fake([FORGOT_FLOW_WA_URL.'/internal/health' => fn () => Http::response(['connection' => $this->whatsappConnection])]);
    Queue::fake();
});

/** Kode OTP asli yang terakhir dikirim ke antrean (hanya ada di payload job). */
function forgotFlowLastOtp(): string
{
    return Queue::pushed(SendPasswordResetOtp::class)->last()->otp;
}

/** Tamu meminta kode untuk nomor terdaftar lalu tiba di halaman verifikasi. */
function forgotFlowRequestCode(string $localPhone = '0812 3456 7890'): mixed
{
    return visit('/forgot-password')
        ->fill('phone', $localPhone)
        ->press('@request-otp-button')
        ->assertPathIs('/verify-otp');
}

it('AUTH-10, design/06: login menampilkan link "Lupa password?" di kanan label Password menuju halaman lupa password', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    $page->assertSeeLink('Lupa password?');

    // Satu baris dengan label Password: link di kanan label, garis tengah vertikalnya bertumpang tindih.
    expect($page->script(<<<'JS'
        () => {
            const label = document.querySelector('label[for="password"]').getBoundingClientRect();
            const link = [...document.querySelectorAll('a')].find((a) => a.textContent.trim() === 'Lupa password?').getBoundingClientRect();

            return link.left > label.right && link.top < label.bottom && link.bottom > label.top;
        }
        JS))->toBeTrue();

    $page->click('Lupa password?')
        ->assertPathIs('/forgot-password')
        ->assertNoJavaScriptErrors();
});

it('AUTH-10, design/06: halaman lupa password berisi h1, teks WhatsApp, field Nomor HP, dan tombol Kirim kode, dan link kode reset (D-205)', function () {
    visit('/forgot-password')
        ->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="auth-card"] h1', 'Lupa password')
        ->assertSee('Masukkan nomor HP akun Anda. Kode dikirim lewat WhatsApp.')
        ->assertSeeIn('label[for="phone"]', 'Nomor HP')
        ->assertSee('Contoh: 0812 3456 7890')
        ->assertAttribute('#phone', 'inputmode', 'tel')
        ->assertAttribute('#phone', 'autocomplete', 'tel')
        ->assertAttribute('#phone', 'aria-describedby', 'phone-help')
        ->assertSeeIn('@request-otp-button', 'Kirim kode')
        ->assertCount('button[type="submit"]', 1)
        ->assertMissing('[data-slot="alert"]')
        ->assertSeeLink('Punya kode reset dari klinik?');
});

it('AUTH-10, PRD §5.7 butir 7: kirim kode menuju verifikasi dengan pesan netral dan isi halaman verifikasi', function () {
    User::factory()->create(['phone' => '6281234567890']);

    forgotFlowRequestCode()
        ->assertNoJavaScriptErrors()
        ->assertSee('Jika nomor terdaftar, kode dikirim lewat WhatsApp.')
        ->assertSeeIn('[data-test="auth-card"] h1', 'Verifikasi kode')
        ->assertSee('Kode dikirim ke 0812••••7890.')
        ->assertDontSee('6281234567890')
        ->assertDontSee('0812 3456 7890')
        ->assertSeeIn('label[for="code"]', 'Kode OTP')
        ->assertAttribute('#code', 'autocomplete', 'one-time-code')
        ->assertAttribute('#code', 'inputmode', 'numeric')
        ->assertAttribute('#code', 'maxlength', '6')
        ->assertCount('input:not([type="hidden"])', 1)
        ->assertSeeIn('#code-help', 'Sisa percobaan: 5.')
        ->assertSeeIn('[data-test="otp-resend-countdown"]', 'Kirim ulang dalam 0:')
        ->assertDontSeeLink('Kirim ulang kode')
        ->assertSeeIn('@verify-otp-button', 'Verifikasi')
        ->assertCount('button[type="submit"]', 1)
        ->assertMissing('[data-slot="alert"]');
});

it('AUTH-10: nomor tidak terdaftar mendapat tampilan yang sama (tidak membocorkan akun)', function () {
    forgotFlowRequestCode('0899 1111 2222')
        ->assertSee('Jika nomor terdaftar, kode dikirim lewat WhatsApp.')
        ->assertSee('Kode dikirim ke 0899••••2222.')
        ->assertSeeIn('#code-help', 'Sisa percobaan: 5.')
        ->assertNoJavaScriptErrors();
});

it('OPS-08, design/06: layanan WhatsApp bermasalah menampilkan alert warning di halaman lupa password', function () {
    $this->whatsappConnection = 'disconnected';

    visit('/forgot-password')
        ->fill('phone', '0812 3456 7890')
        ->press('@request-otp-button')
        ->assertPathIs('/forgot-password')
        ->assertSeeIn('[data-slot="alert"][role="status"].border-warning-border', 'Pengiriman kode sedang bermasalah. Hubungi asisten klinik.')
        ->assertNoJavaScriptErrors();
});

it('D-73, design/04 §2.1: nomor HP berformat tidak valid menampilkan galat di bawah field dan fokus pindah ke field', function () {
    $page = visit('/forgot-password')
        ->fill('phone', 'abc')
        ->press('@request-otp-button')
        ->assertPathIs('/forgot-password')
        ->assertSeeIn('#phone-error', 'Nomor HP tidak valid.')
        ->assertAttribute('#phone', 'aria-invalid', 'true')
        ->assertAttribute('#phone', 'aria-describedby', 'phone-error phone-help')
        ->assertMissing('[data-slot="alert"]')
        ->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'phone');
});

it('AUTH-11, D-199: minta kode lagi sebelum jeda 60 detik menampilkan alert warning dengan sisa detik', function () {
    forgotFlowRequestCode();

    visit('/forgot-password')
        ->fill('phone', '0812 3456 7890')
        ->press('@request-otp-button')
        ->assertPathIs('/forgot-password')
        ->assertSeeIn('[data-slot="alert"].border-warning-border', 'Kirim ulang kode tersedia dalam')
        ->assertSeeIn('[data-slot="alert"].border-warning-border', 'detik.')
        ->assertNoJavaScriptErrors();
});

it('AUTH-11, design/06: kode salah menampilkan pesan di bawah field dan sisa percobaan berkurang', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = forgotFlowRequestCode()
        ->fill('code', '000000')
        ->press('@verify-otp-button')
        ->assertPathIs('/verify-otp')
        ->assertSeeIn('#code-error', 'Kode tidak valid atau sudah tidak berlaku.')
        ->assertSeeIn('#code-help', 'Sisa percobaan: 4.')
        ->assertAttribute('#code', 'aria-invalid', 'true')
        ->assertAttribute('#code', 'aria-describedby', 'code-error code-help')
        ->assertMissing('[data-slot="alert"]')
        ->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'code');
});

it('AUTH-11, D-200, design/06: lima kode salah mengunci verifikasi dengan alert danger dan tombol Minta kode baru', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = forgotFlowRequestCode();

    foreach (range(1, 5) as $attempt) {
        $page->fill('code', '000000')->press('@verify-otp-button');
    }

    $page->assertSeeIn('[data-slot="alert"][role="alert"]', 'Terlalu banyak percobaan. Minta kode baru.')
        ->assertMissing('#code')
        ->assertMissing('@verify-otp-button')
        ->assertMissing('[data-test="otp-resend-countdown"]')
        ->assertSeeIn('@request-new-otp-link', 'Minta kode baru')
        ->assertNoJavaScriptErrors();

    $page->click('@request-new-otp-link')
        ->assertPathIs('/forgot-password')
        ->assertNoJavaScriptErrors();
});

it('AUTH-11, D-200, design/06: kode kedaluwarsa menampilkan alert danger dan tombol Minta kode baru', function () {
    // Masa berlaku 0 menit → halaman verifikasi langsung menerima codeExpired = true (03 §2.2, D-200).
    config(['clinic.otp_valid_minutes' => 0]);

    forgotFlowRequestCode()
        ->assertSeeIn('[data-slot="alert"][role="alert"]', 'Kode sudah tidak berlaku. Minta kode baru.')
        ->assertMissing('#code')
        ->assertMissing('@verify-otp-button')
        ->assertDontSee('Sisa percobaan')
        ->assertSeeIn('@request-new-otp-link', 'Minta kode baru')
        ->assertNoJavaScriptErrors();
});

it('design/06, D-201: setelah hitung mundur habis muncul link Kirim ulang kode menuju halaman lupa password', function () {
    $page = forgotFlowRequestCode();

    // resendAfterSeconds dihitung dari config saat halaman dimuat (D-199); 0 → hitung mundur langsung habis.
    config(['clinic.otp_resend_seconds' => 0]);

    $page->refresh()
        ->assertMissing('[data-test="otp-resend-countdown"]')
        ->assertSeeLink('Kirim ulang kode')
        ->click('Kirim ulang kode')
        ->assertPathIs('/forgot-password')
        ->assertNoJavaScriptErrors();
});

it('AUTH-10, D-200, design/06: kode benar menuju halaman password baru, lalu simpan masuk ke dashboard dengan toast', function () {
    $user = User::factory()->withCurrentConsent()->create(['phone' => '6281234567890']);

    forgotFlowRequestCode()
        ->fill('code', forgotFlowLastOtp())
        ->press('@verify-otp-button')
        ->assertPathIs('/reset-password')
        ->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="auth-card"] h1', 'Buat password baru')
        ->assertSeeIn('label[for="password"]', 'Password baru')
        ->assertSeeIn('label[for="password_confirmation"]', 'Ulangi password')
        ->assertSeeIn('#password-help', 'Minimal 8 karakter.')
        ->assertAttribute('#password', 'autocomplete', 'new-password')
        ->assertAttribute('#password', 'passwordrules', 'minlength: 8;')
        ->assertAttribute('#password', 'aria-describedby', 'password-help')
        ->assertSeeIn('@reset-password-button', 'Simpan password')
        ->assertCount('button[type="submit"]', 1)
        ->fill('password', 'password-baru-aman')
        ->fill('password_confirmation', 'password-baru-aman')
        ->press('@reset-password-button')
        ->assertPathIs('/dashboard')
        ->assertSee('Password Anda berhasil diubah.')
        ->assertNoJavaScriptErrors();

    $this->assertAuthenticatedAs($user);
});

it('design/04 §2.1: password baru terlalu pendek menampilkan galat di bawah field dan fokus pindah ke field', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = forgotFlowRequestCode()
        ->fill('code', forgotFlowLastOtp())
        ->press('@verify-otp-button')
        ->assertPathIs('/reset-password')
        ->fill('password', 'pendek')
        ->fill('password_confirmation', 'pendek')
        ->press('@reset-password-button')
        ->assertPathIs('/reset-password')
        ->assertPresent('#password-error')
        ->assertAttribute('#password', 'aria-invalid', 'true')
        ->assertAttribute('#password', 'aria-describedby', 'password-error password-help')
        ->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'password');
});

it('D-200, D-201: token reset tidak berlaku kembali ke lupa password dengan alert resetExpired', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = forgotFlowRequestCode()
        ->fill('code', forgotFlowLastOtp())
        ->press('@verify-otp-button')
        ->assertPathIs('/reset-password');

    OtpChallenge::query()->update(['reset_token_expires_at' => now()->subMinute()]);

    $page->fill('password', 'password-baru-aman')
        ->fill('password_confirmation', 'password-baru-aman')
        ->press('@reset-password-button')
        ->assertPathIs('/forgot-password')
        ->assertSeeIn('[data-slot="alert"]', 'Waktu membuat password baru sudah habis. Minta kode baru di bawah ini.')
        ->assertNoJavaScriptErrors();
});

it('08-testing §5A, design/07 §5, D-114: alur lupa password dan verifikasi bisa dikerjakan dengan keyboard, fokus terlihat', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = visit('/forgot-password')->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'phone');
    $page->type('#phone', '0812 3456 7890')
        ->keys('#phone', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'request-otp-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys('html > body', ['Enter'])
        ->assertPathIs('/verify-otp')
        ->assertScript('document.activeElement.id', 'code');

    $page->type('#code', forgotFlowLastOtp())
        ->keys('#code', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'verify-otp-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertPathIs('/reset-password')
        ->assertScript('document.activeElement.id', 'password')
        ->assertNoJavaScriptErrors();
});

it('NFR-01, design/06: tiga halaman pemulihan password tidak bergulir horizontal di 390/768/1440', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = forgotFlowRequestCode();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Kode dikirim ke 0812••••7890.');
        $page->screenshot(filename: "mt-t7-3-03-verify-otp-{$width}");

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("verify-otp lebar {$width}");
    }

    $page->fill('code', forgotFlowLastOtp())->press('@verify-otp-button')->assertPathIs('/reset-password');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Minimal 8 karakter.');
        $page->screenshot(filename: "mt-t7-3-03-reset-password-{$width}");

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("reset-password lebar {$width}");
    }

    $page->navigate('/forgot-password');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Kirim kode');
        $page->screenshot(filename: "mt-t7-3-03-forgot-password-{$width}");

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("forgot-password lebar {$width}");
    }
});
