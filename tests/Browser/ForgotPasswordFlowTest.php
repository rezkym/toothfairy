<?php

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/**
 * AUTH-10, AUTH-11, OPS-08, domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP; isi halaman domains/01-auth-account/ui.md §1 baris `auth/forgot-password`, `auth/verify-otp`,
 * `auth/reset-password`; design/04-components/01-buttons-forms.md §3 (field) dan §7 (OTP satu input); design/05-ux-writing.md §15.3 (nomor tersamar); design/06-accessibility.md §Fokus keyboard (fokus);
 * kontrak backend domains/01-auth-account/backend.md §1 dan §5 (D-199, D-200); teks dan keputusan tampilan D-201.
 * Feature test kontrak (props/flash/status) sudah ada di tests/Feature/Otp/PasswordResetOtpTest.php dan tidak diulang
 * di sini (06-testing-pola-browser.md §Kapan Browser dipakai, D-111). Isi halaman dan alert dibuktikan Vitest pages/auth/{forgot-password,verify-otp,reset-password}.test.tsx
 * [D-402]; file ini memeriksa alur ujung-ke-ujung, tata letak terhitung, dan keyboard/fokus.
 */
const FORGOT_FLOW_WA_URL = 'http://whatsapp.test:3001';
const FORGOT_FLOW_HELP_PHONE = '0751-123 456';
/** Tepat 100 karakter, batas panjang Jam layanan (D-611). */
const FORGOT_FLOW_HELP_HOURS = 'Senin–Sabtu, 08.00–16.00 WIB; Minggu dan libur nasional tutup, kecuali janji darurat via telepon ya.';

beforeEach(function () {
    config([
        'services.whatsapp.url' => FORGOT_FLOW_WA_URL,
        'services.whatsapp.secret' => 'rahasia-uji-browser-otp',
    ]);
    // Hasil kirim baru diungkap setelah 5 detik nyata (D-809); asersi Pest Browser hanya diulang sampai 5 detik dan `->wait()` tidak
    // dipakai (06-testing-pola-browser.md §Penantian), jadi jeda ungkap dinolkan di test ini saja. Kode produksi tetap 5 detik.
    config(['clinic.otp_delivery_reveal_seconds' => 0]);
    Http::preventStrayRequests();
    $this->whatsappConnection = 'connected';
    // Status pesan di antrean layanan: urutan `$this->statusQueue` dulu, lalu `$this->statusDefault`; pesan yang tidak pernah
    // diantrekan (nomor tak terdaftar) tidak dikenal layanan (404 = antrean siap, D-810).
    $this->statusQueue = [];
    $this->statusDefault = 'accepted_by_client';
    Http::fake([
        FORGOT_FLOW_WA_URL.'/internal/sessions' => fn () => whatsappMainSessionResponse(['connection' => $this->whatsappConnection]),
        FORGOT_FLOW_WA_URL.'/internal/messages' => fn (Request $request) => whatsappEnqueueAccepted($request),
        FORGOT_FLOW_WA_URL.'/internal/messages/*' => function (Request $request) {
            $requestId = rawurldecode(basename((string) parse_url($request->url(), PHP_URL_PATH)));
            if (! in_array($requestId, array_column(whatsappEnqueuedMessages(), 'request_id'), true)) {
                return whatsappMessageNotFound();
            }

            return whatsappMessageStatus($request, array_shift($this->statusQueue) ?? $this->statusDefault);
        },
    ]);
    Queue::fake();
});

/** Kode OTP asli yang terakhir masuk antrean layanan (hanya ada di body `POST /internal/messages`, D-805). */
function forgotFlowLastOtp(): string
{
    return whatsappLastEnqueuedOtp();
}

/** Tamu meminta kode untuk nomor terdaftar lalu tiba di halaman verifikasi. */
function forgotFlowRequestCode(string $localPhone = '0812 3456 7890'): mixed
{
    return visit('/forgot-password')
        ->fill('phone', $localPhone)
        ->press('@request-otp-button')
        ->assertPathIs('/verify-otp');
}

it('AUTH-10, domains/01-auth-account/ui.md §1: login menampilkan link "Lupa password?" di kanan label Password menuju halaman lupa password', function () {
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

it('AUTH-10, domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP (respons netral): kirim kode menuju verifikasi dengan pesan netral dan nomor tersamar', function () {
    User::factory()->create(['phone' => '6281234567890']);

    forgotFlowRequestCode()
        ->assertNoJavaScriptErrors()
        ->assertSee('Jika nomor terdaftar, kode dikirim lewat WhatsApp.')
        ->assertSeeIn('[data-test="auth-card"] h1', 'Verifikasi kode')
        ->assertSee('Masukkan kode dari WhatsApp nomor 0812••••7890.')
        ->assertDontSee('6281234567890')
        ->assertDontSee('0812 3456 7890');
});

it('D-73, design/04-components/01-buttons-forms.md §5: nomor HP berformat tidak valid menampilkan galat di bawah field dan fokus pindah ke field', function () {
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

it('AUTH-11, domains/01-auth-account/ui.md §1: kode salah menampilkan pesan di bawah field dan sisa percobaan berkurang', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = forgotFlowRequestCode()
        ->fill('code', '000000')
        ->press('@verify-otp-button')
        ->assertPathIs('/verify-otp')
        ->assertSeeIn('#code-error', 'Kode tidak valid atau sudah tidak berlaku.')
        ->assertSeeIn('#code-help', 'Sisa percobaan: 4.')
        ->assertAttribute('#code', 'aria-invalid', 'true')
        ->assertAttribute('#code', 'aria-describedby', 'code-error code-help')
        // Alert hasil kirim selalu tampil (D-814); selain itu tidak ada alert.
        ->assertMissing('[data-slot="alert"]:not([data-test="otp-delivery"])')
        ->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'code');
});

it('AUTH-10, D-200, domains/01-auth-account/ui.md §1: kode benar menuju halaman password baru, lalu simpan masuk ke dashboard dengan toast', function () {
    $user = User::factory()->withCurrentConsent()->create(['phone' => '6281234567890']);

    forgotFlowRequestCode()
        ->fill('code', forgotFlowLastOtp())
        ->press('@verify-otp-button')
        ->assertPathIs('/reset-password')
        ->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="auth-card"] h1', 'Buat password baru')
        ->fill('password', 'password-baru-aman')
        ->fill('password_confirmation', 'password-baru-aman')
        ->press('@reset-password-button')
        ->assertPathIs('/dashboard')
        ->assertSee('Password Anda berhasil diubah.')
        ->assertNoJavaScriptErrors();

    $this->assertAuthenticatedAs($user);
});

it('design/04-components/01-buttons-forms.md §5: password baru terlalu pendek menampilkan galat di bawah field dan fokus pindah ke field', function () {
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

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, D-114: alur lupa password dan verifikasi bisa dikerjakan dengan keyboard, fokus terlihat', function () {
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

it('NFR-01, domains/01-auth-account/ui.md §1: tiga halaman pemulihan password tidak bergulir horizontal di 390/768/1440', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = forgotFlowRequestCode();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Masukkan kode dari WhatsApp nomor 0812••••7890.');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("verify-otp lebar {$width}");
    }

    $page->fill('code', forgotFlowLastOtp())->press('@verify-otp-button')->assertPathIs('/reset-password');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Minimal 8 karakter.');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("reset-password lebar {$width}");
    }

    $page->navigate('/forgot-password');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Kirim kode');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("forgot-password lebar {$width}");
    }
});

it('PK-17a, D-656, B1: kontak bantuan dengan jam layanan 100 karakter tidak bergulir horizontal di 390/768/1440 dan tautan telepon terlihat', function () {
    expect(mb_strlen(FORGOT_FLOW_HELP_HOURS))->toBe(100);
    SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactPhone->value, 'value' => FORGOT_FLOW_HELP_PHONE]);
    SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactHours->value, 'value' => FORGOT_FLOW_HELP_HOURS]);

    $page = visit('/forgot-password')->assertNoJavaScriptErrors();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Butuh bantuan?');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("forgot-password dengan kontak bantuan lebar {$width}");
        expect($page->script(<<<'JS'
            () => {
                const link = document.querySelector('[data-test="help-contact"] a[href^="tel:"]');
                const rect = link.getBoundingClientRect();
                const hours = document.querySelector('[data-test="help-contact"] span').getBoundingClientRect();

                return {
                    href: link.getAttribute('href'),
                    text: link.textContent,
                    visible: rect.width > 0 && rect.height > 0 && rect.left >= 0 && rect.right <= window.innerWidth,
                    hoursInside: hours.left >= 0 && hours.right <= window.innerWidth,
                };
            }
            JS))->toBe(['href' => 'tel:0751123456', 'text' => FORGOT_FLOW_HELP_PHONE, 'visible' => true, 'hoursInside' => true]);
    }
});

it('PK-17a, D-114, B2: tautan telepon dapat dicapai dengan Tab dan cincin fokusnya sama dengan tautan lain', function () {
    SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactPhone->value, 'value' => FORGOT_FLOW_HELP_PHONE]);

    $page = visit('/forgot-password')->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'phone')
        ->keys('#phone', ['Tab'])
        ->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("href")', '/reset-code')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("href")', 'tel:0751123456')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('T2-t, 12-whatsapp-service/spec.md §4.11 butir 4–5, keputusan user 18 Des 2026 (B2), D-814, D-114, NFR-01: hasil kirim tampil tanpa muat ulang dari sedang mengirim ke teks netral, dan keadaan gagal memberi tautan telepon yang dicapai dengan Tab, di 390/768/1440', function () {
    User::factory()->create(['phone' => '6281234567890']);
    SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactPhone->value, 'value' => FORGOT_FLOW_HELP_PHONE]);
    // Dua permintaan kode tiap lebar (terkirim, lalu gagal sesudah hasil beku dihapus permintaan baru, D-820) melebihi batas per jam bawaan.
    config(['clinic.otp_requests_per_hour' => 10]);
    $page = visit('/forgot-password')->assertNoJavaScriptErrors();

    foreach ([390, 768, 1440] as $width) {
        // Jeda kirim ulang tahap terakhir 120 detik (D-654): lewati agar tiap lebar meminta kode baru.
        $this->travel(config('clinic.otp_resend_seconds')[2] + 1)->seconds();
        // Halaman awal dan dua cek pertama masih antre, lalu layanan menerima pesan.
        $this->statusQueue = ['queued', 'queued', 'queued'];
        $this->statusDefault = 'accepted_by_client';

        $page->resize($width, 900)->navigate('/forgot-password')
            ->fill('phone', '0812 3456 7890')
            ->press('@request-otp-button')
            ->assertPathIs('/verify-otp')
            ->assertSeeIn('[data-test="otp-delivery"]', 'Sedang mengirim kode…')
            ->assertPresent('[data-test="freshness-indicator"]')
            ->assertSeeIn('[data-test="otp-delivery"]', 'Jika nomor terdaftar, kode dikirim lewat WhatsApp.')
            ->assertMissing('[data-test="freshness-indicator"]')
            ->assertPathIs('/verify-otp')
            ->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("verify-otp terkirim lebar {$width}");

        // D-820: hasil terkirim yang sudah pasti dikunci di sesi, jadi muat ulang tidak berubah walau jawaban layanan menjadi gagal.
        $this->statusDefault = 'failed';
        $page->refresh()
            ->assertSeeIn('[data-test="otp-delivery"]', 'Jika nomor terdaftar, kode dikirim lewat WhatsApp.')
            ->assertDontSee('Sistem gagal mengirim Kode OTP.');

        // Permintaan kode baru menghapus hasil beku dan dinilai lagi (D-820).
        $this->travel(config('clinic.otp_resend_seconds')[2] + 1)->seconds();
        $page->navigate('/forgot-password')
            ->fill('phone', '0812 3456 7890')
            ->press('@request-otp-button')
            ->assertPathIs('/verify-otp')
            ->assertSeeIn('[data-slot="alert"][data-variant="warning"]', 'Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: '.FORGOT_FLOW_HELP_PHONE.'.')
            ->assertPresent('#code')
            ->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("verify-otp gagal lebar {$width}");

        // Isian kode memakai autoFocus; fokus dilepas agar Tab dimulai dari awal halaman (persiapan, bukan bukti keyboard).
        $page->script('() => document.activeElement.blur()');
        tabUntilFocused($page, 'otp-delivery-failed-phone')
            ->assertScript('document.activeElement.getAttribute("href")', 'tel:0751123456')
            ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }
});
