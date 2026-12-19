<?php

use App\Enums\WhatsappDeliveryState;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * OPS-02, OPS-04, TC-32 (bagian status); halaman `admin/whatsapp` (domains/11-admin-settings/ui.md §1 baris admin/whatsapp, D-202 kontrak
 * domains/11-admin-settings/backend.md §1 dan §5, teks D-203): status koneksi + "Diperiksa pada", QR + langkah saat perlu pairing, alert galat
 * in-place (aturan emas #8), tabel pengiriman, "Muat ulang" (router.reload, tanpa polling), "Pairing ulang" → dialog
 * konfirmasi (design/04-components/05-overlays-feedback.md §1) → POST → toast (design/04-components/05-overlays-feedback.md §7), menu design/03-layout-navigation-sidebar.md §2.1, fokus design/06-accessibility.md §Fokus keyboard + D-114, K1 D-111.
 * Isi per state/tone sudah dibuktikan Vitest komponen; [D-402] isi halaman keadaan Terhubung (judul, h1, badge, "Diperiksa pada",
 * tabel pengiriman, tanpa tombol utama) kini di `pages/admin/whatsapp.test.tsx`; di sini hanya alur ujung-ke-ujung, keyboard, dan tata letak.
 */
const WA_FLOW_URL = 'http://whatsapp.test:3001';
const WA_FLOW_QR = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
const WA_FLOW_CARD = '[data-test="whatsapp-status-card"]';
const WA_FLOW_DIALOG = '[data-test="pairing-reset-dialog"]';

beforeEach(function () {
    config(['services.whatsapp.url' => WA_FLOW_URL, 'services.whatsapp.secret' => 'rahasia-uji-browser-whatsapp']);
    $this->travelTo(Carbon::parse('2026-11-13 10:00:00', 'UTC'));
    Http::preventStrayRequests();
    $this->waHealth = 'connected';
    $this->waReset = [200, ['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => true]];
    Http::fake([
        WA_FLOW_URL.'/internal/sessions' => fn () => $this->waHealth === 'gagal_koneksi'
            ? Http::failedConnection()
            : whatsappMainSessionResponse(['connection' => $this->waHealth]),
        WA_FLOW_URL.'/internal/sessions/main/pairing-qr' => fn () => Http::response(['qr' => WA_FLOW_QR]),
        WA_FLOW_URL.'/internal/sessions/main/reset' => function () {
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
    return Http::recorded(fn (Request $request) => $request->url() === WA_FLOW_URL.'/internal/sessions/main/reset')->count();
}

it('OPS-04, domains/12-whatsapp-service/backend.md §1, D-203: perlu pairing — QR dari service dengan alt dan langkah, tanpa Pairing ulang; layanan mati → alert in-place', function () {
    $this->waHealth = 'needs_pairing';

    waFlowPage()
        ->assertSeeIn('[data-test="whatsapp-connection-badge"]', 'Perlu scan QR')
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
    $page = waFlowPage()->assertSeeIn('[data-test="whatsapp-connection-badge"]', 'Tersambung');

    $this->waHealth = 'disconnected';

    $page->click('@whatsapp-reload-button')
        ->assertSeeIn('[data-test="whatsapp-connection-badge"]', 'Terputus')
        ->assertSeeIn('[data-test="whatsapp-disconnected-alert"]', 'Bila tetap terputus, gunakan Pairing ulang.')
        ->assertPathIs('/admin/whatsapp');
});

it('OPS-04, D-202, design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Fokus keyboard: dialog Paksa pairing ulang — keyboard, Escape, fokus kembali, konfirmasi POST → toast + QR', function () {
    $page = waFlowPage();

    // Tulisan "Pairing ulang" merah = warna terhitung sama dengan token --danger-foreground, bukan sekadar nama kelas [D-404].
    $page->assertScript(textColorIsDangerForeground('[data-test="pairing-reset-button"]'), true);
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
        ->assertScript('document.querySelector(\'[data-test="confirm-pairing-reset-button"]\').dataset.variant === "destructive"', true);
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
        ->assertSeeIn('[data-test="whatsapp-connection-badge"]', 'Perlu scan QR')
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

it('NFR-01, design/03-layout-navigation.md §3.2 dan §6, design/04-components/01-buttons-forms.md §1, D-111 K1: 390/768/1440 tanpa scroll horizontal, satu h1, tabel ↔ daftar, QR muat, target sentuh', function () {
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
