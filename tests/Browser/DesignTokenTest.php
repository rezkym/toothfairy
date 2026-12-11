<?php

/**
 * Nilai harapan diambil dari keputusan tema UI D-252 (nilai token tema oranye/netral hangat dari kode
 * eksperimen yang ditetapkan user; status dan brand pink tidak berubah), bukan dari perilaku render.
 *
 * Warna dibandingkan dalam bentuk hex sRGB: warna hasil hitung browser (format apa pun,
 * mis. oklch) digambar ke canvas 1×1 lalu dibaca kembali sebagai byte RGB.
 */
function hexOfComputedColor(string $elementExpression, string $property): string
{
    return <<<JS
        () => {
            const element = {$elementExpression};
            const color = getComputedStyle(element).{$property};
            const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            context.fillStyle = color;
            context.fillRect(0, 0, 1, 1);
            const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;

            return '#' + [red, green, blue].map((value) => value.toString(16).padStart(2, '0')).join('').toUpperCase();
        }
        JS;
}

function probeWithStyle(string $style): string
{
    return "(() => { const probe = document.createElement('div'); probe.style.cssText = '{$style}'; document.body.appendChild(probe); return probe; })()";
}

it('D-252: latar login --background, tombol utama --primary, token warna sesuai keputusan tema (status dan brand pink sesuai design/02-design-tokens.md §5), radius dasar 12px', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    // Satu kunjungan memeriksa semuanya; selisih dikumpulkan per nama (token atau butir) agar satu kegagalan tidak menutupi yang lain
    // dan pesan gagal menyebut ID sumber dan nama token (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar [D-111]).
    $selisih = [];
    $periksa = function (string $nama, string $diharapkan, string $didapat) use (&$selisih): void {
        if ($didapat !== $diharapkan) {
            $selisih[$nama] = "diharapkan {$diharapkan}, didapat {$didapat}";
        }
    };

    // design/02-design-tokens.md §2: latar halaman (html) memakai --background.
    $periksa('D-252 html background', '#DBE2DA', $page->script(hexOfComputedColor('document.documentElement', 'backgroundColor')));

    // design/02-design-tokens.md §2: tombol utama login memakai --primary dengan teks putih.
    $button = "document.querySelector('[data-test=\"login-button\"]')";
    $periksa('D-252 tombol login background', '#C94500', $page->script(hexOfComputedColor($button, 'backgroundColor')));
    $periksa('D-252 tombol login color', '#FFFFFF', $page->script(hexOfComputedColor($button, 'color')));

    // design/02-design-tokens-ukuran.md §7.3: radius dasar --radius = 12px.
    $periksa('D-252 --radius', '12px', $page->script('() => getComputedStyle('.probeWithStyle('border-radius: var(--radius)').').borderTopLeftRadius'));

    $tokens = [
        // Brand dan aksi utama (oranye)
        ['--primary', '#C94500'],
        ['--primary-foreground', '#FFFFFF'],
        ['--background', '#DBE2DA'],
        ['--brand-pink', '#F3A2BE'],
        ['--brand-pink-soft', '#FCE7EF'],
        ['--primary-active', '#9A3400'],
        ['--primary-soft', '#FFF0E6'],
        // Netral
        ['--foreground', '#1C1C1F'],
        ['--muted-foreground', '#55555A'],
        ['--placeholder', '#6B6B70'],
        ['--card', '#FFFFFF'],
        ['--popover', '#FFFFFF'],
        ['--muted', '#F7F7F6'],
        ['--secondary', '#F3F3F2'],
        ['--accent', '#F2F2F1'],
        ['--border', '#EBEBEA'],
        ['--rule', '#F1F1F0'],
        ['--input', '#8A8A8F'],
        ['--ring', '#C94500'],
        ['--tab-active', '#232227'],
        // §5 Status
        ['--info-solid', '#2563EB'],
        ['--info-soft', '#EFF6FF'],
        ['--info-foreground', '#1E40AF'],
        ['--info-border', '#BFDBFE'],
        ['--success-solid', '#15803D'],
        ['--success-soft', '#F0FDF4'],
        ['--success-foreground', '#166534'],
        ['--success-border', '#BBF7D0'],
        ['--warning-solid', '#B45309'],
        ['--warning-soft', '#FFFBEB'],
        ['--warning-foreground', '#92400E'],
        ['--warning-border', '#FDE68A'],
        ['--danger-solid', '#DC2626'],
        ['--destructive', '#DC2626'],
        ['--danger-soft', '#FEF2F2'],
        ['--danger-foreground', '#991B1B'],
        ['--danger-border', '#FECACA'],
        ['--neutral-foreground', '#3A3A3F'],
    ];

    foreach ($tokens as [$token, $expectedHex]) {
        $periksa("D-252 {$token}", $expectedHex, $page->script(hexOfComputedColor(probeWithStyle("background-color: var({$token})"), 'backgroundColor')));
    }

    expect($selisih)->toBe([], 'nilai yang tidak sesuai keputusan tema D-252');
});

it('DL-47: bayangan melayang --shadow-float = 0 8px 24px rgb(17 24 39 / 0.12) (design/02-design-tokens.md §8)', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();
    $probe = probeWithStyle('box-shadow: var(--shadow-float)');

    expect($page->script("() => getComputedStyle({$probe}).boxShadow"))->toBe('rgba(17, 24, 39, 0.12) 0px 8px 24px 0px');
});

it('DL-46: teks halaman memakai Plus Jakarta Sans dan hanya font itu yang dimuat; angka tabular-nums punya lebar sama, "111" selebar "888" (design/02-design-tokens.md §6.1)', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    $hasil = $page->script(<<<'JS'
        async () => {
            await document.fonts.ready;
            const faces = [...document.fonts];
            const measure = (text) => {
                const probe = document.createElement('span');
                probe.className = 'tabular-nums';
                probe.textContent = text;
                document.body.appendChild(probe);

                return probe.getBoundingClientRect().width;
            };

            return {
                bodyFamily: getComputedStyle(document.body).fontFamily,
                declaredFamilies: [...new Set(faces.map((face) => face.family.replaceAll('"', '')))],
                loadedFamilies: [...new Set(faces.filter((face) => face.status === 'loaded').map((face) => face.family.replaceAll('"', '')))],
                widths: { '111': measure('111'), '888': measure('888') },
            };
        }
        JS);

    expect($hasil['bodyFamily'])->toContain('Plus Jakarta Sans')
        ->and($hasil['declaredFamilies'])->not->toBeEmpty()
        ->each->toContain('Plus Jakarta Sans')
        ->and($hasil['loadedFamilies'])->not->toBeEmpty()
        ->each->toContain('Plus Jakarta Sans');
    expect($hasil['widths']['111'])->toBeGreaterThan(0)
        ->and($hasil['widths']['111'])->toBe($hasil['widths']['888']);
});
