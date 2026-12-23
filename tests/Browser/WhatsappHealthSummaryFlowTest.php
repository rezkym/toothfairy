<?php

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

// D-890, D-897. Pengukuran memakai latar aktual badge dan baris di peramban.
const WHS_FLOW_URL = 'http://whatsapp.test:3001';

beforeEach(function () {
    config(['services.whatsapp.url' => WHS_FLOW_URL, 'services.whatsapp.secret' => 'rahasia-uji-browser-ringkasan']);
    $this->travelTo(Carbon::parse('2026-11-13 10:00:00', 'UTC'));
    Http::preventStrayRequests();
    $padang = Branch::factory()->create(['name' => 'Cabang Padang']);
    $bukittinggi = Branch::factory()->create(['name' => 'Cabang Bukittinggi']);
    Branch::factory()->create(['name' => 'Cabang '.str_repeat('a', 33)]);
    Http::fake([
        WHS_FLOW_URL.'/internal/sessions' => whatsappSessionsResponse([
            ['key' => 'main', 'connection' => 'connected', 'account' => ['phone' => '6289876543210', 'name' => 'Klinik Edrizal'], 'last_connected_at' => null],
            ['key' => "branch:{$padang->id}", 'connection' => 'disconnected', 'account' => null, 'last_connected_at' => null],
            ['key' => "branch:{$bukittinggi->id}", 'connection' => 'needs_pairing', 'account' => null, 'last_connected_at' => null],
        ]),
    ]);
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin);
});

function whsFlowPage(int $width = 1440): mixed
{
    return visit('/admin/whatsapp')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: nama cabang 40 karakter dan akun tanpa scroll horizontal di 390/768/1440', function () {
    $page = visit('/admin/whatsapp');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn('[data-test="whatsapp-number-table"]', 'Cabang '.str_repeat('a', 33))
            ->assertSeeIn('[data-test="whatsapp-number-table"]', 'Klinik Edrizal');
        expect($page->script('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'))->toBeTrue("lebar {$width}");
    }
});

it('design/06-accessibility.md §Kontras dan penanda status: kontras empat badge dan keterangan nomor utama minimal 4,5 banding 1; status dibaca sebagai teks tanpa live region', function () {
    $contrast = <<<'JS'
() => {
    const probe = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const rgb = (c) => { probe.fillStyle = '#000'; probe.fillStyle = c; probe.fillRect(0, 0, 1, 1); return [...probe.getImageData(0, 0, 1, 1).data].slice(0, 3); };
    const lin = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; };
    const lum = ([r, g, b]) => 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
    const table = document.querySelector('[data-test="whatsapp-number-table"]');
    if (!table) return false;
    const labels = ['success','danger','warning','neutral'].map(tone => table.querySelector(`[data-tone="${tone}"]`));
    labels.push(table.querySelector('[data-test="whatsapp-main-fallback"]'));
    return labels.every(el => {
        if (!el || el.closest('[role="alert"],[aria-live]')) return false;
        const layers = [];
        for (let node=el; node; node=node.parentElement) layers.unshift(getComputedStyle(node).backgroundColor);
        probe.clearRect(0,0,1,1);
        for (const color of layers) {
            probe.fillStyle=color;
            probe.fillRect(0,0,1,1);
        }
        const background = probe.getImageData(0,0,1,1).data;
        if (background[3] !== 255) return false;
        const a=lum(rgb(getComputedStyle(el).color)), b=lum(background);
        return (Math.max(a,b)+0.05)/(Math.min(a,b)+0.05) >= 4.5;
    });
}
JS;

    whsFlowPage()->assertSeeIn('[data-test="whatsapp-main-fallback"]', '(memakai nomor utama)')
        ->assertScript($contrast, true);
});
