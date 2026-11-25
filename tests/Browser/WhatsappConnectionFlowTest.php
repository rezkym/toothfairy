<?php

use App\Enums\WhatsappDeliveryState;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * OPS-02, OPS-04, TC-32 (bagian status); halaman `admin/whatsapp` (design/06 §5 baris admin/whatsapp, D-202 kontrak
 * 03-system-design §2.2, teks D-203): status koneksi + "Diperiksa pada", QR + langkah saat perlu pairing, alert galat
 * in-place (aturan emas #8), tabel pengiriman, "Muat ulang" (router.reload, tanpa polling), "Pairing ulang" → dialog
 * konfirmasi (design/04 §8.1) → POST → toast (design/04 §9), menu design/03 §2.1, fokus design/07 §5 + D-114, K1 D-111.
 * Isi per state/tone sudah dibuktikan Vitest komponen; di sini hanya alur ujung-ke-ujung, keyboard, dan tata letak.
 */
const WA_FLOW_URL = 'http://whatsapp.test:3001';
const WA_FLOW_QR = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
const WA_FLOW_CARD = '[data-test="whatsapp-status-card"]';
const WA_FLOW_DIALOG = '[data-test="pairing-reset-dialog"]';
const WA_FLOW_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-whatsapp"]';

beforeEach(function () {
    config(['services.whatsapp.url' => WA_FLOW_URL, 'services.whatsapp.secret' => 'rahasia-uji-browser-whatsapp']);
    $this->travelTo(Carbon::parse('2026-11-13 10:00:00', 'UTC'));
    Http::preventStrayRequests();
    $this->waHealth = 'connected';
    $this->waReset = [200, ['connection' => 'needs_pairing', 'device_unlinked' => true]];
    Http::fake([
        WA_FLOW_URL.'/internal/health' => fn () => $this->waHealth === 'gagal_koneksi'
            ? Http::failedConnection()
            : Http::response(['connection' => $this->waHealth]),
        WA_FLOW_URL.'/internal/pairing-qr' => fn () => Http::response(['qr' => WA_FLOW_QR]),
        WA_FLOW_URL.'/internal/pairing/reset' => function () {
            $this->waHealth = 'needs_pairing';

            return Http::response($this->waReset[1], $this->waReset[0]);
        },
    ]);
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin);
});

function waFlowPage(int $width = 1440): mixed
{
    return visit('/admin/whatsapp')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function waFlowResetRequests(): int
{
    return Http::recorded(fn (Request $request) => $request->url() === WA_FLOW_URL.'/internal/pairing/reset')->count();
}

it('OPS-02, OPS-04, D-202, D-203: terhubung — judul, h1, badge, diperiksa pada zona klinik, tabel pengiriman, menu aktif', function () {
    WhatsappDeliveryAttempt::factory()->create([
        'otp_challenge_id' => OtpChallenge::factory()->create(['phone' => '6281234567890'])->id,
        'attempt_number' => 2, 'delivery_state' => WhatsappDeliveryState::AcceptedByClient,
        'created_at' => '2026-11-13 09:50:00',
    ]);

    waFlowPage()
        ->assertTitleContains('WhatsApp')
        ->assertScript('document.querySelector("main h1").textContent', 'WhatsApp')
        ->assertSeeIn('[data-test="whatsapp-connection-badge"]', 'Terhubung')
        ->assertSeeIn('[data-test="whatsapp-checked-at"]', 'Diperiksa pada 13 Nov 2026, 17.00')
        ->assertSeeIn('[data-test="whatsapp-delivery-table"]', '0812••••7890')
        ->assertSeeIn('[data-test="whatsapp-delivery-table"]', 'Diterima layanan WhatsApp')
        ->assertDontSee('6281234567890')
        ->assertDontSee('0812 3456 7890')
        ->assertMissing('[data-test="whatsapp-qr"]')
        ->assertCount('main button.bg-primary', 0)
        ->assertSeeIn(WA_FLOW_NAV, 'WhatsApp')
        ->assertAttribute('[data-sidebar="sidebar"] [data-active="true"][data-test^="nav-"]', 'data-test', 'nav-admin-whatsapp');
});

it('OPS-04, PRD §10.5, D-203: perlu pairing — QR dari service dengan alt dan langkah, tanpa Pairing ulang; layanan mati → alert in-place', function () {
    $this->waHealth = 'needs_pairing';

    waFlowPage()
        ->assertSeeIn('[data-test="whatsapp-connection-badge"]', 'Perlu pairing')
        ->assertAttribute('[data-test="whatsapp-qr"]', 'src', WA_FLOW_QR)
        ->assertAttribute('[data-test="whatsapp-qr"]', 'alt', 'Kode QR untuk menautkan WhatsApp klinik')
        ->assertSeeIn('[data-test="whatsapp-pairing-steps"]', 'Ketuk Tautkan perangkat.')
        ->assertMissing('[data-test="pairing-reset-button"]')
        ->assertScript('localStorage.length + sessionStorage.length', 0);

    $this->waHealth = 'gagal_koneksi';

    waFlowPage()
        ->assertSeeIn(WA_FLOW_CARD.' [role="alert"]', 'Status tidak dapat diperiksa')
        ->assertSeeIn(WA_FLOW_CARD.' [role="alert"]', 'Layanan WhatsApp tidak dapat dihubungi.')
        ->assertMissing('[data-test="whatsapp-connection-badge"]')
        ->assertMissing('[data-test="pairing-reset-button"]')
        ->assertPresent('[data-test="whatsapp-reload-button"]');
});

it('D-202: Muat ulang membaca status terbaru tanpa pindah halaman', function () {
    $page = waFlowPage()->assertSeeIn('[data-test="whatsapp-connection-badge"]', 'Terhubung');

    $this->waHealth = 'disconnected';

    $page->click('@whatsapp-reload-button')
        ->assertSeeIn('[data-test="whatsapp-connection-badge"]', 'Terputus')
        ->assertSeeIn('[data-test="whatsapp-disconnected-alert"]', 'Bila tetap terputus, gunakan Pairing ulang.')
        ->assertPathIs('/admin/whatsapp');
});

it('OPS-04, D-202, design/04 §8.1, design/07 §5: dialog Paksa pairing ulang — keyboard, Escape, fokus kembali, konfirmasi POST → toast + QR', function () {
    $page = waFlowPage();

    $page->script('() => document.querySelector(\'[data-test="whatsapp-reload-button"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@whatsapp-reload-button', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'pairing-reset-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys('@pairing-reset-button', ['Enter'])
        ->assertPresent(WA_FLOW_DIALOG)
        ->assertSeeIn(WA_FLOW_DIALOG, 'Paksa pairing ulang?')
        ->assertSeeIn(WA_FLOW_DIALOG, 'Tautan WhatsApp klinik saat ini akan diputus dan kode OTP tidak bisa dikirim sampai kode QR baru dipindai. Pasien yang lupa password akan diarahkan menghubungi asisten klinik.')
        ->assertScript('document.activeElement.dataset.test', 'cancel-pairing-reset-button')
        ->assertScript('document.querySelector(\'[data-test="confirm-pairing-reset-button"]\').textContent.trim()', 'Paksa pairing ulang')
        ->assertScript('document.querySelector(\'[data-test="confirm-pairing-reset-button"]\').className.includes("bg-destructive")', true);
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    // Escape yang ditekan saat dialog masih beranimasi tidak menutupnya (D-111 b): tunggu animasi selesai.
    $page->assertScript('document.querySelector(\'[data-test="pairing-reset-dialog"]\').getAnimations().length === 0', true)
        ->keys(WA_FLOW_DIALOG, ['Escape'])
        ->assertMissing(WA_FLOW_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'pairing-reset-button');
    expect(waFlowResetRequests())->toBe(0);

    $page->click('@pairing-reset-button')
        ->assertPresent(WA_FLOW_DIALOG)
        ->click('@confirm-pairing-reset-button')
        ->assertSee('Pairing ulang dimulai. Pindai kode QR baru dengan WhatsApp klinik.')
        ->assertMissing(WA_FLOW_DIALOG)
        ->assertSeeIn('[data-test="whatsapp-connection-badge"]', 'Perlu pairing')
        ->assertPresent('[data-test="whatsapp-qr"]')
        ->assertScript('document.activeElement.id', 'whatsapp-status-title')
        ->assertNoJavaScriptErrors();
    expect(waFlowResetRequests())->toBe(1);
});

it('D-202: pairing ulang gagal → toast galat dari server, status tetap tampil', function () {
    $this->waReset = [500, ['error_code' => 'reset_failed']];

    waFlowPage()
        ->click('@pairing-reset-button')
        ->click('@confirm-pairing-reset-button')
        ->assertSee('Pairing ulang gagal dimulai. Periksa status layanan lalu coba lagi.')
        ->assertMissing(WA_FLOW_DIALOG)
        ->assertPresent('[data-test="whatsapp-connection-badge"]');
});

it('NFR-01, design/03 §4 §6, design/04 §1, D-111 K1: 390/768/1440 tanpa scroll horizontal, satu h1, tabel ↔ daftar, QR muat, target sentuh', function () {
    $this->waHealth = 'needs_pairing';
    WhatsappDeliveryAttempt::factory()->create([
        'delivery_state' => WhatsappDeliveryState::ConnectionDisconnected, 'error_code' => 'needs_pairing',
    ]);
    $page = visit('/admin/whatsapp');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'WhatsApp')
            ->assertPresent('[data-test="whatsapp-qr"]');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            // Lebar isi gambar (tanpa padding putih 16px dan border), D-203 (d).
            ->and($page->script('() => { const qr = document.querySelector(\'[data-test="whatsapp-qr"]\'); const style = getComputedStyle(qr); return Math.round(qr.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)); }'))->toBe(256, "lebar {$width}")
            ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test="whatsapp-delivery-table"] thead\')).position !== "absolute"'))
            ->toBe($width >= 768, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="whatsapp-reload-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");
    }

    $this->waHealth = 'connected';
    $page->resize(390, 900)->refresh()->assertNoJavaScriptErrors();
    expect($page->script('() => Math.round(document.querySelector(\'[data-test="pairing-reset-button"]\').getBoundingClientRect().height)'))->toBeGreaterThanOrEqual(44)
        ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse();
});
