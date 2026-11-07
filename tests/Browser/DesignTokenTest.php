<?php

/**
 * Nilai harapan diambil dari tabel project_doc/design/02-design-tokens.md, bukan dari app.css.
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

it('DL-47: latar halaman login memakai --background (design/02 §2)', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();

    expect($page->script(hexOfComputedColor('document.body', 'backgroundColor')))->toBe('#F0F9F8');
});

it('DL-47: tombol utama login memakai --primary dengan teks putih (design/02 §2)', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();
    $button = "document.querySelector('[data-test=\"login-button\"]')";

    expect($page->script(hexOfComputedColor($button, 'backgroundColor')))->toBe('#007599')
        ->and($page->script(hexOfComputedColor($button, 'color')))->toBe('#FFFFFF');
});

it('DL-47: token warna §2–§5 bernilai sesuai tabel design/02', function (string $token, string $expectedHex) {
    $page = visit('/login')->assertNoJavaScriptErrors();
    $probe = probeWithStyle("background-color: var({$token})");

    expect($page->script(hexOfComputedColor($probe, 'backgroundColor')))->toBe($expectedHex);
})->with([
    // §2 Warna brand
    ['--brand-teal', '#007599'],
    ['--primary', '#007599'],
    ['--primary-foreground', '#FFFFFF'],
    ['--brand-mint', '#F0F9F8'],
    ['--background', '#F0F9F8'],
    ['--brand-pink', '#F3A2BE'],
    ['--brand-pink-soft', '#FCE7EF'],
    // §3 Teal turunan
    ['--primary-hover', '#00627F'],
    ['--primary-active', '#005068'],
    ['--primary-soft', '#E0F2F6'],
    // §4 Netral
    ['--foreground', '#111827'],
    ['--muted-foreground', '#4B5563'],
    ['--placeholder', '#6B7280'],
    ['--card', '#FFFFFF'],
    ['--popover', '#FFFFFF'],
    ['--muted', '#F3F6F6'],
    ['--secondary', '#EEF4F4'],
    ['--accent', '#EEF4F4'],
    ['--sidebar-hover', '#E4F0EF'],
    ['--border', '#E3EAE9'],
    ['--rule', '#EEF3F2'],
    ['--input', '#7E8C8B'],
    ['--ring', '#007599'],
    ['--tab-active', '#111827'],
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
    ['--neutral-solid', '#4B5563'],
    ['--neutral-soft', '#F3F6F6'],
    ['--neutral-foreground', '#374151'],
    ['--neutral-border', '#E3EAE9'],
]);

it('DL-47: radius dasar --radius = 10px (design/02 §7.3)', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();
    $probe = probeWithStyle('border-radius: var(--radius)');

    expect($page->script("() => getComputedStyle({$probe}).borderTopLeftRadius"))->toBe('10px');
});

it('DL-47: bayangan melayang --shadow-float = 0 8px 24px rgb(17 24 39 / 0.12) (design/02 §8)', function () {
    $page = visit('/login')->assertNoJavaScriptErrors();
    $probe = probeWithStyle('box-shadow: var(--shadow-float)');

    expect($page->script("() => getComputedStyle({$probe}).boxShadow"))->toBe('rgba(17, 24, 39, 0.12) 0px 8px 24px 0px');
});
