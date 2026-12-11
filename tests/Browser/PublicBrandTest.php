<?php

/**
 * D-281 (menggantikan pilihan logo D-280 butir 3), design/03-layout-navigation.md §Kerangka publik: merek top bar publik = teks nama klinik dari
 * shared prop `name` (= APP_NAME), tanpa kotak/ikon logo, tidak boleh terpotong (boleh turun ke baris kedua), tanpa scroll
 * horizontal, tombol "Masuk" dan "Daftar akun" tidak berubah (44px di ponsel <768px, 40px di atasnya), tautan beranda memenuhi area
 * sentuh yang sama (design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh, DESIGN.md aturan 10: ≥44px di <768px, ≥40px di atasnya), nama paling banyak satu baris di 390/768/1440 dan
 * paling banyak dua baris di 360 (design/03-layout-navigation.md §Kerangka publik, hitungan baris diukur pada elemen teks nama), fokus tautan beranda terlihat.
 * Pola K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar): satu `it()`, lebar berurutan 360/390/768/1440.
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
            const name = link.firstElementChild;

            return {
                icons: link.querySelectorAll('svg, img').length,
                text: link.textContent.trim(),
                clipped: clipped.length,
                nameLines: Math.round(name.getBoundingClientRect().height / parseFloat(getComputedStyle(name).lineHeight)),
                linkHeight: Math.round(link.getBoundingClientRect().height),
                scrollsHorizontally: document.documentElement.scrollWidth > document.documentElement.clientWidth,
                loginHeight: Math.round(login.getBoundingClientRect().height),
                registerHeight: Math.round(register.getBoundingClientRect().height),
                loginText: login.textContent.trim(),
                registerText: register.textContent.trim(),
            };
        }
        JS;
}

it('D-281: merek publik teks nama klinik tanpa ikon, tidak terpotong, nama paling banyak 1 baris (2 di 360), tautan dan tombol memenuhi area sentuh, tanpa scroll horizontal, fokus terlihat di 360/390/768/1440', function () {
    $page = visit('/jadwal');

    foreach (PUBLIC_BRAND_WIDTHS as $width) {
        // refresh() memuat ulang halaman sehingga fokus kembali ke awal sebelum Tab ditekan.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@public-top-bar');

        $buttonHeight = $width < 768 ? 44 : 40;

        $probe = $page->script(publicBrandProbe());

        // D-281 (2): nama "boleh" turun ke baris kedua; yang dikunci hanya batas atasnya (menolak tiga baris), bukan keadaan terukur.
        expect($probe['nameLines'])->toBeLessThanOrEqual($width <= 360 ? 2 : 1, "lebar {$width}");
        unset($probe['nameLines']);

        expect($probe)->toBe([
            'icons' => 0,
            'text' => config('app.name'),
            'clipped' => 0,
            'linkHeight' => $buttonHeight,
            'scrollsHorizontally' => false,
            'loginHeight' => $buttonHeight,
            'registerHeight' => $buttonHeight,
            'loginText' => 'Masuk',
            'registerText' => 'Daftar akun',
        ], "lebar {$width}");

        $page->keys('html > body', 'Tab');
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
        expect($page->script("() => document.activeElement.getAttribute('href')"))->toBe('/', "lebar {$width}");
    }
});
