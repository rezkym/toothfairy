<?php

/**
 * D-281 (menggantikan pilihan logo D-280 butir 3), design/03 §1 kerangka publik: merek top bar publik = teks nama klinik dari
 * shared prop `name` (= APP_NAME), tanpa kotak/ikon logo, tidak boleh terpotong (boleh turun ke baris kedua), tanpa scroll
 * horizontal, tombol "Masuk" dan "Daftar akun" tidak berubah (44px di ponsel <768px, 40px di atasnya), fokus tautan beranda terlihat.
 * Pola K1 (08-testing §3): satu `it()`, lebar berurutan 360/390/768/1440.
 */
const PUBLIC_BRAND_WIDTHS = [360, 390, 768, 1440];

function publicBrandProbe(): string
{
    return <<<'JS'
        () => {
            const bar = document.querySelector('[data-test="public-top-bar"]');
            const link = bar.querySelector('a[href="/"]');
            const [login, register] = bar.querySelectorAll('nav a');
            const clipped = [link, ...link.querySelectorAll('*')].filter((element) => element.scrollWidth > element.clientWidth);
            const lineHeight = parseFloat(getComputedStyle(link).lineHeight) || link.getBoundingClientRect().height;

            return {
                icons: link.querySelectorAll('svg, img').length,
                text: link.textContent.trim(),
                clipped: clipped.length,
                lines: Math.round(link.getBoundingClientRect().height / lineHeight) <= 2,
                scrollsHorizontally: document.documentElement.scrollWidth > document.documentElement.clientWidth,
                loginHeight: Math.round(login.getBoundingClientRect().height),
                registerHeight: Math.round(register.getBoundingClientRect().height),
                loginText: login.textContent.trim(),
                registerText: register.textContent.trim(),
            };
        }
        JS;
}

it('D-281: merek publik teks nama klinik tanpa ikon, tidak terpotong, tanpa scroll horizontal, tombol tetap, fokus terlihat di 360/390/768/1440', function () {
    $page = visit('/jadwal');

    foreach (PUBLIC_BRAND_WIDTHS as $width) {
        // refresh() memuat ulang halaman sehingga fokus kembali ke awal sebelum Tab ditekan.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@public-top-bar');

        $buttonHeight = $width < 768 ? 44 : 40;

        expect($page->script(publicBrandProbe()))->toBe([
            'icons' => 0,
            'text' => config('app.name'),
            'clipped' => 0,
            'lines' => true,
            'scrollsHorizontally' => false,
            'loginHeight' => $buttonHeight,
            'registerHeight' => $buttonHeight,
            'loginText' => 'Masuk',
            'registerText' => 'Daftar akun',
        ], "lebar {$width}");

        $page->screenshot(filename: "d281-publik-{$width}");

        $page->keys('html > body', 'Tab');
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
        expect($page->script("() => document.activeElement.getAttribute('href')"))->toBe('/', "lebar {$width}");
    }
});
