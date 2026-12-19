<?php

use App\Enums\WhatsappDeliveryState;
use App\Models\Branch;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

// OPS-02, OPS-04, D-890, D-893–895. Alur per sesi, fokus keyboard dan pengukuran K1.
const WA_FLOW_URL = 'http://whatsapp.test:3001';
const WA_FLOW_QR = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
const WA_FLOW_TABLE = '[data-test="whatsapp-number-table"]';
const WA_FLOW_DIALOG = '[role="dialog"]';
const WA_FLOW_DIALOG_SETTLED = <<<'JS'
() => {
    const dialogs = document.querySelectorAll('[role="dialog"][data-state="open"]');
    return dialogs.length === 1 && dialogs[0].getAnimations({subtree:true}).every(a => a.playState !== 'running');
}
JS;

beforeEach(function () {
    config(['services.whatsapp.url' => WA_FLOW_URL, 'services.whatsapp.secret' => 'rahasia-uji-browser-whatsapp']);
    $this->travelTo(Carbon::parse('2026-11-13 10:00:00', 'UTC'));
    Http::preventStrayRequests();
    Branch::factory()->create(['id' => 3, 'name' => 'Cabang Padang']);
    $this->waHealth = 'connected';
    $this->waReset = [200, ['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => true]];
    Http::fake([
        WA_FLOW_URL.'/internal/sessions' => fn () => $this->waHealth === 'gagal_koneksi'
            ? Http::failedConnection()
            : whatsappSessionsResponse($this->waSessions ?? [
                ['key' => 'main', 'connection' => $this->waHealth, 'account' => null, 'last_connected_at' => null],
                ['key' => 'branch:3', 'connection' => 'needs_pairing', 'account' => null, 'last_connected_at' => null],
            ]),
        WA_FLOW_URL.'/internal/sessions/branch%3A3/pairing-qr' => Http::response(['qr' => WA_FLOW_QR]),
        WA_FLOW_URL.'/internal/sessions/main/pairing-qr' => fn () => Http::response(['qr' => WA_FLOW_QR]),
        WA_FLOW_URL.'/internal/sessions/main/reset' => function () {
            if ($this->waReset[0] === 200) {
                $this->waHealth = 'needs_pairing';
            }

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

it('D-894: Scan QR cabang membuka gambar, Kembali menutup dialog dengan fokus yang tersedia', function () {
    waFlowPage()->click('[aria-label="Scan QR Cabang Padang"]')
        ->assertPathIs('/admin/whatsapp/branches/3/qr')
        ->assertScript(WA_FLOW_DIALOG_SETTLED, true)
        ->assertSeeIn(WA_FLOW_DIALOG, 'Pindai kode QR WhatsApp Cabang Padang')
        ->assertAttribute('[data-test="whatsapp-qr"]', 'src', WA_FLOW_QR)
        ->assertAttribute('[data-test="whatsapp-qr"]', 'alt', 'Kode QR untuk menautkan WhatsApp Cabang Padang')
        ->assertSeeIn('[data-test="whatsapp-pairing-steps"]', 'Ketuk Tautkan perangkat.')
        ->assertScript('localStorage.length + sessionStorage.length', 0)
        ->click('@whatsapp-qr-back')
        ->assertPathIs('/admin/whatsapp')
        ->assertMissing(WA_FLOW_DIALOG)
        ->assertScript('document.activeElement !== document.body && document.activeElement !== null', true)
        ->assertNoJavaScriptErrors();
});

it('OPS-08, D-887: gangguan layanan mengganti tabel nomor tanpa menghilangkan pengiriman', function () {
    $this->waHealth = 'gagal_koneksi';
    waFlowPage()->assertSeeIn('main [role="alert"]', 'Status tidak dapat diperiksa')
        ->assertSeeIn('main [role="alert"]', 'Layanan WhatsApp tidak dapat dihubungi.')
        ->assertMissing(WA_FLOW_TABLE)
        ->assertPresent('[data-test="whatsapp-delivery-table"]')
        ->assertPresent('[data-test="whatsapp-reload-button"]');
});

it('D-890: Muat ulang membaca status terbaru tanpa pindah halaman', function () {
    $page = waFlowPage()->assertSeeIn(WA_FLOW_TABLE.' tbody tr:first-child [data-slot="badge"]', 'Tersambung');
    $this->waHealth = 'disconnected';
    $page->click('@whatsapp-reload-button')
        ->assertSeeIn(WA_FLOW_TABLE.' tbody tr:first-child', 'Terputus')
        ->assertPathIs('/admin/whatsapp');
});

it('D-893: keyboard saja membuka Hapus sesi cabang, Kembali terfokus dan Esc mengembalikan fokus ke menu', function () {
    $page = waFlowPage();
    tabUntilFocused($page, 'whatsapp-menu-3');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertScript('document.activeElement.textContent', 'Sambung ulang')
        ->keys('html > body', ['End'])
        ->assertScript('document.activeElement.textContent', 'Hapus sesi')
        ->keys('html > body', ['Enter'])
        ->assertScript(WA_FLOW_DIALOG_SETTLED, true)
        ->assertSeeIn(WA_FLOW_DIALOG, 'Hapus sesi WhatsApp Cabang Padang?')
        ->assertScript('document.activeElement.textContent', 'Kembali')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Escape'])
        ->assertMissing(WA_FLOW_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'whatsapp-menu-3')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertNoJavaScriptErrors();
    Http::assertNotSent(fn (Request $request) => $request->method() === 'DELETE');
});

it('OPS-04, D-893: Sambung ulang dengan keyboard, Esc kembali ke pemicu, konfirmasi sekali membuka QR', function () {
    $page = waFlowPage();
    tabUntilFocused($page, 'whatsapp-reload-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Sambung ulang Nomor utama (OTP)')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertScript(textColorIsDangerForeground('[aria-label="Sambung ulang Nomor utama (OTP)"]'), true)
        ->keys('html > body', ['Enter'])
        ->assertScript(WA_FLOW_DIALOG_SETTLED, true)
        ->assertScript('document.activeElement.textContent', 'Kembali')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Escape'])
        ->assertMissing(WA_FLOW_DIALOG)
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Sambung ulang Nomor utama (OTP)');
    expect(waFlowResetRequests())->toBe(0);
    $page->keys('html > body', ['Enter'])->assertScript(WA_FLOW_DIALOG_SETTLED, true)
        ->click('[role="dialog"] button[data-variant="destructive"]')
        ->assertPathIs('/admin/whatsapp/main/qr')
        ->assertSee('Sambung ulang WhatsApp nomor utama dimulai. Pindai kode QR baru.')
        ->assertPresent('[data-test="whatsapp-qr"]')
        ->assertScript('document.activeElement.closest("[role=dialog]") !== null', true)
        ->assertNoJavaScriptErrors();
    expect(waFlowResetRequests())->toBe(1);
});

it('D-893: sambung ulang gagal menampilkan toast server dan mempertahankan status', function () {
    $this->waReset = [500, ['error_code' => 'reset_failed']];
    waFlowPage()->click('[aria-label="Sambung ulang Nomor utama (OTP)"]')
        ->assertScript(WA_FLOW_DIALOG_SETTLED, true)
        ->click('[role="dialog"] button[data-variant="destructive"]')
        ->assertSee('Sambung ulang WhatsApp nomor utama gagal dimulai. Periksa status layanan lalu coba lagi.')
        ->assertMissing(WA_FLOW_DIALOG)->assertSeeIn(WA_FLOW_TABLE.' tbody tr:first-child [data-slot="badge"]', 'Tersambung');
});

it('NFR-01, D-111 K1, D-893: 390/768/1440 tanpa gulir halaman, satu h1, tabel responsif dan target aksi', function () {
    WhatsappDeliveryAttempt::factory()->create(['delivery_state' => WhatsappDeliveryState::ConnectionDisconnected, 'error_code' => 'needs_pairing']);
    Branch::factory()->create(['name' => 'Cabang '.str_repeat('b', 33)]);
    $page = visit('/admin/whatsapp');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertPresent(WA_FLOW_TABLE)->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';
        $page->assertScript("document.querySelector('{$heading}').textContent", 'WhatsApp');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter(h=>h.offsetParent!==null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="whatsapp-reload-button"]\').getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");
        foreach (['whatsapp-number-table', 'whatsapp-delivery-table'] as $id) {
            expect($page->script("() => getComputedStyle(document.querySelector('[data-test=\"{$id}\"] thead')).position !== 'absolute'"))->toBe($width >= 768, "lebar {$width}");
        }
        $heights = $page->script(<<<'JS'
() => [...document.querySelectorAll('[data-test="whatsapp-number-table"] tbody :is(button,a)')].map(el=>Math.round(el.getBoundingClientRect().height))
JS);
        expect($heights)->toBe(array_fill(0, 5, $width < 768 ? 44 : 32), "lebar {$width}");
    }
});

it('D-203, D-894: gambar QR tetap 256 px dan dialog muat di 390/768/1440', function () {
    $page = visit('/admin/whatsapp/branches/3/qr');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertScript(WA_FLOW_DIALOG_SETTLED, true)
            ->assertPresent('[data-test="whatsapp-qr"]')->assertNoJavaScriptErrors();
        expect($page->script('() => { const el = document.querySelector("[role=dialog]"); return el.scrollWidth <= el.clientWidth && document.documentElement.scrollWidth <= innerWidth; }'))->toBeTrue("lebar {$width}")
            ->and($page->script('() => { const qr = document.querySelector(\'[data-test="whatsapp-qr"]\'); const style = getComputedStyle(qr); return Math.round(qr.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)); }'))->toBe(256, "lebar {$width}");
    }
});

/** @return list<array<string, mixed>> */
function waFlowTableSessions(): array
{
    Branch::factory()->create(['id' => 5, 'name' => 'Cabang Bukittinggi']);
    Branch::factory()->create(['id' => 7, 'name' => 'Cabang Solok']);

    return [
        ['key' => 'main', 'connection' => 'connected', 'account' => ['phone' => '6281234567890', 'name' => 'Klinik Dr. Edrizal Anis'], 'last_connected_at' => '2026-11-13T01:15:00.000Z'],
        ['key' => 'branch:3', 'connection' => 'disconnected', 'account' => null, 'last_connected_at' => null],
        ['key' => 'branch:5', 'connection' => 'needs_pairing', 'account' => null, 'last_connected_at' => null],
    ];
}

/** @return array{rows: int, right: list<float>, frameRight: float, scrollWidth: int, clientWidth: int} */
function waFlowActionLayout(mixed $page): array
{
    return $page->script(<<<'JS'
() => {
    const table = document.querySelector('[data-test="whatsapp-number-table"]');
    const frame = table.closest('[data-slot="table-frame"]');
    const actions = [...table.querySelectorAll('tbody :is(button,a)')];
    return {
        rows: table.tBodies[0].rows.length,
        right: actions.map(action => action.getBoundingClientRect().right),
        frameRight: frame.getBoundingClientRect().right,
        scrollWidth: frame.scrollWidth,
        clientWidth: frame.clientWidth,
    };
}
JS);
}

it('D-898: pada 768 px semua aksi baris terlihat tanpa menggulir tabel nomor', function (bool $branchAdmin) {
    $this->waSessions = waFlowTableSessions();
    if ($branchAdmin) {
        $this->actingAs(User::factory()->withCurrentConsent()->adminOf(Branch::findOrFail(3))->create());
    }

    $page = waFlowPage(768)->assertSeeIn(WA_FLOW_TABLE, 'Cabang Padang')
        ->assertScript('document.fonts.status', 'loaded');
    $layout = waFlowActionLayout($page);

    expect($layout['rows'])->toBe($branchAdmin ? 1 : 4)
        ->and($layout['right'])->not->toBeEmpty()
        ->each->toBeLessThanOrEqual($layout['frameRight']);
    expect($layout['scrollWidth'])->toBeLessThanOrEqual($layout['clientWidth']);
})->with(['Superadmin' => false, 'Admin cabang' => true]);

it('D-898: pada 1440 px semua aksi baris terlihat tanpa menggulir tabel nomor Superadmin', function () {
    $this->waSessions = waFlowTableSessions();
    $page = waFlowPage(1440)->assertSeeIn(WA_FLOW_TABLE, 'Cabang Solok')
        ->assertScript('document.fonts.status', 'loaded');
    $layout = waFlowActionLayout($page);

    expect($layout['rows'])->toBe(4)
        ->and($layout['right'])->not->toBeEmpty()
        ->each->toBeLessThanOrEqual($layout['frameRight']);
    expect($layout['scrollWidth'])->toBeLessThanOrEqual($layout['clientWidth']);
});

it('T-2, UI selaras butir 3: pada 1440 px setiap judul kolom, nama dan waktu terakhir tersambung di tabel nomor Superadmin satu baris', function () {
    $this->waSessions = waFlowTableSessions();
    $page = waFlowPage(1440)
        ->assertSeeIn(WA_FLOW_TABLE.' tbody tr:first-child', '13 Nov 2026, 08.15 WIB')
        ->assertSeeIn(WA_FLOW_TABLE, 'Cabang Bukittinggi')
        ->assertScript('document.fonts.status', 'loaded');

    $lines = $page->script(<<<'JS'
() => {
    const table = document.querySelector('[data-test="whatsapp-number-table"]');
    const heads = [...table.querySelectorAll('thead th')];
    const main = table.querySelector('tbody tr');
    const branch = [...table.querySelectorAll('tbody td:first-child p')].find(p => p.textContent === 'Cabang Bukittinggi');
    const last = heads.find(th => th.textContent === 'Terakhir tersambung');
    const lines = el => {
        const range = document.createRange();
        range.selectNodeContents(el);
        return range.getClientRects().length;
    };
    return {
        heads: heads.map(th => lines(th.firstElementChild ?? th)),
        main: lines(main.querySelector('td:first-child p')),
        branch: lines(branch),
        fallback: lines(table.querySelector('[data-test="whatsapp-main-fallback"]')),
        last: lines(main.cells[last.cellIndex].querySelector('span:last-child')),
    };
}
JS);

    expect($lines['heads'])->toBe(array_fill(0, 7, 1))
        ->and($lines['main'])->toBe(1)
        ->and($lines['branch'])->toBe(1)
        ->and($lines['fallback'])->toBe(1)
        ->and($lines['last'])->toBe(1);
});
