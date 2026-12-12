<?php

/**
 * D-398 butir 2a, design/02-design-tokens.md §6.1: file huruf utama (Plus Jakarta Sans Variable, subset latin) diunduh
 * paling awal lewat `<link rel="preload" as="font" type="font/woff2" crossorigin>` di `resources/views/app.blade.php`,
 * dan URL-nya sama dengan yang dirujuk CSS hasil build (supaya file tidak terunduh dua kali).
 *
 * Tanpa `withoutVite()`: halaman dirender dengan manifest Vite hasil `npm run build`, seperti yang dipakai pengguna.
 * Harapan diambil dari CSS build di `public/build`, bukan dari `Vite::asset()`, supaya tidak berputar pada kode yang diuji.
 */

/** Semua tag `<link ...>` di HTML sebagai peta atribut (atribut tanpa nilai, mis. `crossorigin`, bernilai ''). */
function linkTags(string $html): array
{
    preg_match_all('/<link\s[^>]*>/i', $html, $matches);

    return array_map(function (string $tag): array {
        preg_match_all('/([a-zA-Z-]+)(?:="([^"]*)")?/', trim($tag, '<>/ '), $pairs, PREG_SET_ORDER);
        $attributes = [];
        foreach (array_slice($pairs, 1) as $pair) {
            $attributes[strtolower($pair[1])] = $pair[2] ?? '';
        }

        return $attributes;
    }, $matches[0]);
}

function loginHtml(): string
{
    return test()->get('/login')->assertOk()->getContent();
}

/** Isi tiap blok `@font-face{...}` di CSS. */
function fontFaceBlocks(string $css): array
{
    preg_match_all('/@font-face\s*\{[^}]*\}/', $css, $matches);

    return $matches[0];
}

/** Isi CSS hasil build yang dirujuk `<link rel="stylesheet">` pada halaman yang sama. */
function builtStylesheet(string $html): string
{
    $stylesheets = array_values(array_filter(
        linkTags($html),
        fn (array $link) => ($link['rel'] ?? '') === 'stylesheet' && str_contains($link['href'] ?? '', '/build/assets/app-'),
    ));
    expect($stylesheets)->toHaveCount(1);

    return file_get_contents(public_path(parse_url($stylesheets[0]['href'], PHP_URL_PATH)));
}

it('D-398 (2a), design/02-design-tokens.md §6.1: halaman memuat tepat satu preload huruf woff2 dengan atribut crossorigin', function () {
    $fontPreloads = array_values(array_filter(
        linkTags(loginHtml()),
        fn (array $link) => ($link['rel'] ?? '') === 'preload' && ($link['as'] ?? '') === 'font',
    ));

    expect($fontPreloads)->toHaveCount(1)
        ->and($fontPreloads[0])->toHaveKey('crossorigin')
        ->and($fontPreloads[0]['type'] ?? null)->toBe('font/woff2')
        ->and($fontPreloads[0]['href'] ?? '')->toContain('/build/assets/plus-jakarta-sans-latin-wght-normal-');
});

it('D-398 (2a), design/02-design-tokens.md §6.1: href preload sama dengan file subset latin yang dirujuk CSS build', function () {
    $html = loginHtml();
    $css = builtStylesheet($html);

    // Blok @font-face subset latin = unicode-range diawali "U+??," (latin-ext mulai "U+100-", dan seterusnya).
    $latinFaces = array_values(array_filter(
        fontFaceBlocks($css),
        fn (string $face) => str_contains($face, 'Plus Jakarta Sans Variable') && str_contains($face, 'unicode-range:U+??,'),
    ));
    expect($latinFaces)->toHaveCount(1);
    preg_match('/url\(([^)]+\.woff2)\)/', $latinFaces[0], $cssUrl);
    expect($cssUrl)->not->toBeEmpty();

    $preload = collect(linkTags($html))->first(fn (array $link) => ($link['rel'] ?? '') === 'preload' && ($link['as'] ?? '') === 'font');

    expect($preload)->not->toBeNull()
        ->and(parse_url($preload['href'], PHP_URL_PATH))->toBe(parse_url(trim($cssUrl[1], '"\''), PHP_URL_PATH));
});

// Penjaga aturan design/02-design-tokens.md §6.1 (D-398 butir 2b). Langsung hijau saat ditulis (build memang sudah begitu): bukan bukti merah.
it('D-398 (2b), design/02-design-tokens.md §6.1: setiap @font-face di CSS build memakai font-display: swap', function () {
    $faces = fontFaceBlocks(builtStylesheet(loginHtml()));

    expect($faces)->not->toBeEmpty();
    foreach ($faces as $face) {
        expect($face)->toContain('font-display:swap');
    }
});
