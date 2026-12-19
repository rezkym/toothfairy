<?php

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * MT-T11.2-03 (OPS-02, D-241 butir 2–3, OQ-29): kartu status `admin/whatsapp` menampilkan Sehat/Bermasalah, akun
 * pengirim, dan keterangan gagal 24 jam. Isi per kondisi dibuktikan Vitest (`whatsapp-status-card.test.tsx`); data oleh
 * Feature `WhatsappHealthSummaryTest`. File ini terpisah dari `WhatsappConnectionFlowTest` (jalur M10 mengubah datasetnya).
 * [D-402] Isi Sehat/Bermasalah, akun, dan keterangan gagal dipindah ke Vitest (`whatsapp-status-card`, `pages/admin/whatsapp`) dan
 * Feature `WhatsappHealthSummaryTest`; tersisa tata letak dan kontras yang butuh browser sungguhan.
 */
const WHS_FLOW_URL = 'http://whatsapp.test:3001';

beforeEach(function () {
    config(['services.whatsapp.url' => WHS_FLOW_URL, 'services.whatsapp.secret' => 'rahasia-uji-browser-ringkasan']);
    $this->travelTo(Carbon::parse('2026-11-13 10:00:00', 'UTC'));
    Http::preventStrayRequests();
    $this->whsHealth = ['connection' => 'connected', 'account' => ['phone' => '6289876543210', 'name' => 'Klinik Edrizal']];
    Http::fake([
        WHS_FLOW_URL.'/internal/sessions' => fn () => $this->whsHealth === 'gagal_koneksi' ? Http::failedConnection() : whatsappMainSessionResponse($this->whsHealth),
        WHS_FLOW_URL.'/internal/sessions/main/pairing-qr' => Http::response(['qr' => null]),
    ]);
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin);
});

function whsFlowPage(int $width = 1440): mixed
{
    return visit('/admin/whatsapp')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: ringkasan dan akun tanpa scroll horizontal di 390/768/1440', function () {
    $page = visit('/admin/whatsapp');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn('[data-test="whatsapp-summary"]', 'Sehat');
        expect($page->script('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'))->toBeTrue("lebar {$width}");
    }
});

it('design/06-accessibility.md §Kontras dan penanda status: kontras teks status Sehat dan Bermasalah >= 4,5:1 pada kartu putih; status dibaca sebagai teks tanpa live region', function () {
    $contrast = <<<'JS'
() => {
    const probe = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const rgb = (c) => { probe.fillStyle = '#000'; probe.fillStyle = c; probe.fillRect(0, 0, 1, 1); return [...probe.getImageData(0, 0, 1, 1).data].slice(0, 3); };
    const lin = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; };
    const lum = ([r, g, b]) => 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
    const el = document.querySelector('[data-test="whatsapp-summary"]');
    const a = lum(rgb(getComputedStyle(el).color)); const b = lum(rgb(getComputedStyle(document.querySelector('[data-test="whatsapp-status-card"] > *')).backgroundColor));
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05) >= 4.5;
}
JS;

    whsFlowPage()->assertScript($contrast, true)
        ->assertScript('document.querySelector(\'[data-test="whatsapp-summary"]\').closest(\'[role="alert"],[aria-live]\') === null', true);
    $this->whsHealth = 'gagal_koneksi';
    whsFlowPage()->assertScript($contrast, true);
});
