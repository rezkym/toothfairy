<?php

use App\Models\User;

/**
 * Kerangka auth: design/06 §1 dan keputusan D-47 butir (4) — kartu putih maks 440px di tengah
 * layar mint, merek teks D-46 di atas kartu (tanpa ikon), radius 16px, border, tanpa bayangan,
 * padding 20px (ponsel <768px 16px), h1 24px (ponsel 20px)/600, gutter layar 16px.
 * Nilai warna dari design/02 §2 (D-252: --background #DBE2DA, --card #FFFFFF, --border #EBEBEA).
 *
 * Kerangka pasien ponsel (bottom nav, design/03 §3, D-47) dipasang untuk halaman `patient/*` sejak
 * MT-T1.9-02; halaman pasien pertama = `patient/family-members/index`.
 */
const AUTH_SHELL = '[data-test="auth-shell"]';
const AUTH_CARD = '[data-test="auth-card"]';
const AUTH_BRAND = '[data-test="auth-brand"]';

function authShellHexOf(string $selector, string $property): string
{
    return <<<JS
        () => {
            const color = getComputedStyle(document.querySelector('{$selector}')).{$property};
            const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            context.fillStyle = color;
            context.fillRect(0, 0, 1, 1);
            const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;

            return '#' + [red, green, blue].map((value) => value.toString(16).padStart(2, '0')).join('').toUpperCase();
        }
        JS;
}

function authShellBox(string $selector, string $property): string
{
    return "() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().{$property})";
}

function authShellStyle(string $selector, string $property): string
{
    return "() => getComputedStyle(document.querySelector('{$selector}')).{$property}";
}

function visitLoginAt(int $width, int $height = 900): mixed
{
    return visit('/login')->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
}

it('D-252: kerangka auth berlatar --background (bersama gradien) dengan kartu putih 440px di tengah layar (design/06 §1)', function () {
    $page = visitLoginAt(1440);

    expect($page->script(authShellHexOf(AUTH_SHELL, 'backgroundColor')))->toBe('#DBE2DA')
        ->and($page->script(authShellHexOf(AUTH_CARD, 'backgroundColor')))->toBe('#FFFFFF')
        ->and($page->script(authShellBox(AUTH_CARD, 'width')))->toBe(440);

    $cardCenter = $page->script("() => { const box = document.querySelector('".AUTH_CARD."').getBoundingClientRect(); return box.left + box.width / 2; }");
    expect(abs($cardCenter - 720))->toBeLessThanOrEqual(1);

    // Blok merek + kartu berada di tengah tinggi layar.
    $verticalOffset = $page->script("() => { const block = document.querySelector('".AUTH_BRAND."').parentElement.getBoundingClientRect(); return Math.abs(block.top - (window.innerHeight - block.bottom)); }");
    expect($verticalOffset)->toBeLessThanOrEqual(1);
});

it('DL-49: kartu auth radius 16px, border 1px --border, tanpa bayangan, padding 20px (D-47)', function () {
    $page = visitLoginAt(1440);

    expect($page->script(authShellStyle(AUTH_CARD, 'borderTopLeftRadius')))->toBe('16px')
        ->and($page->script(authShellStyle(AUTH_CARD, 'borderTopWidth')))->toBe('1px')
        ->and($page->script(authShellHexOf(AUTH_CARD, 'borderTopColor')))->toBe('#EBEBEA')
        ->and($page->script(authShellStyle(AUTH_CARD, 'boxShadow')))->toMatch('/^(none|(rgba\(0, 0, 0, 0\) 0px 0px 0px 0px(, )?)+)$/')
        ->and($page->script(authShellStyle(AUTH_CARD, 'paddingTop')))->toBe('20px')
        ->and($page->script(authShellStyle(AUTH_CARD, 'paddingLeft')))->toBe('20px');
});

it('DL-49: merek teks satu nama (D-46, D-278 (3)) tampil di atas kartu tanpa ikon gambar', function () {
    $page = visitLoginAt(1440);

    $page->assertSeeIn(AUTH_BRAND, 'Klinik Gigi Dr. Edrizal')
        ->assertDontSeeIn(AUTH_BRAND, 'Poli Gigi')
        ->assertDontSeeIn(AUTH_BRAND, 'Klinik Dr. Edrizal Anis')
        ->assertMissing(AUTH_BRAND.' svg')
        ->assertMissing(AUTH_BRAND.' img');

    expect($page->script(authShellBox(AUTH_BRAND, 'bottom')))
        ->toBeLessThanOrEqual($page->script(authShellBox(AUTH_CARD, 'top')));
});

it('D-281, design/07 §5: tautan merek di atas kartu memenuhi area sentuh (≥44px di <768px, ≥40px di atasnya) dan tampilan teks tidak berubah', function () {
    $page = visit('/login');

    foreach ([360, 390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent(AUTH_BRAND);

        expect($page->script(authShellBox(AUTH_BRAND, 'height')))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => { const brand = document.querySelector('".AUTH_BRAND."'); return brand.scrollWidth <= brand.clientWidth; }"))->toBeTrue("lebar {$width}")
            ->and($page->script(authShellStyle(AUTH_BRAND.' span', 'fontSize')))->toBe('16px', "lebar {$width}")
            ->and($page->script(authShellStyle(AUTH_BRAND.' span', 'fontWeight')))->toBe('600', "lebar {$width}");
    }
});

it('DL-49: h1 di dalam kartu 24px/600 dan form login kit tampil di kartu', function () {
    $page = visitLoginAt(1440);

    $page->assertPresent(AUTH_CARD.' h1')
        ->assertPresent(AUTH_CARD.' form')
        ->assertPresent(AUTH_CARD.' [data-test="login-button"]');

    expect($page->script(authShellStyle(AUTH_CARD.' h1', 'fontSize')))->toBe('24px')
        ->and($page->script(authShellStyle(AUTH_CARD.' h1', 'fontWeight')))->toBe('600')
        ->and($page->script("() => document.querySelectorAll('h1').length"))->toBe(1);
});

it('DL-49: di tablet 768px kartu tetap 440px dengan padding 20px', function () {
    $page = visitLoginAt(768);

    expect($page->script(authShellBox(AUTH_CARD, 'width')))->toBe(440)
        ->and($page->script(authShellStyle(AUTH_CARD, 'paddingTop')))->toBe('20px');
});

it('DL-49: di ponsel 390px kartu selebar layar dikurangi gutter 16px, padding 16px, h1 20px', function () {
    $page = visitLoginAt(390);

    expect($page->script(authShellBox(AUTH_CARD, 'left')))->toBe(16)
        ->and($page->script(authShellBox(AUTH_CARD, 'width')))->toBe(358)
        ->and($page->script(authShellStyle(AUTH_CARD, 'paddingTop')))->toBe('16px')
        ->and($page->script(authShellStyle(AUTH_CARD, 'paddingLeft')))->toBe('16px')
        ->and($page->script(authShellStyle(AUTH_CARD.' h1', 'fontSize')))->toBe('20px')
        ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse();
});

const PATIENT_BOTTOM_NAV = '[data-test="patient-bottom-nav"]';

function visitFamilyMembersAsPatientAt(int $width): mixed
{
    test()->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create());

    return visit('/family-members')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('DL-49, D-47: bottom nav pasien tampil di ponsel/tablet dengan tinggi 56px, item ≥ 56×48px, dan item aktif', function (int $width) {
    $page = visitFamilyMembersAsPatientAt($width);

    $page->assertVisible(PATIENT_BOTTOM_NAV)
        ->assertAttribute(PATIENT_BOTTOM_NAV.' a[href$="/family-members"]', 'aria-current', 'page')
        ->assertAttributeMissing(PATIENT_BOTTOM_NAV.' a[href$="/settings/profile"]', 'aria-current');

    // Urutan design/03 §3, lima tujuan (Beranda [D-137], Daftar [D-118 butir 6], Keluarga, Riwayat [D-192 a; harapan lama
    // tanpa Riwayat diubah atas izin D-192 g], Akun).
    expect($page->script("() => [...document.querySelectorAll('".PATIENT_BOTTOM_NAV." a')].map((a) => a.textContent.trim())"))
        ->toBe(['Beranda', 'Daftar', 'Keluarga', 'Riwayat', 'Akun'])
        ->and($page->script("() => Math.round(document.querySelector('".PATIENT_BOTTOM_NAV." ul').getBoundingClientRect().height)"))->toBe(56)
        ->and($page->script("() => getComputedStyle(document.querySelector('".PATIENT_BOTTOM_NAV."')).position"))->toBe('fixed')
        ->and($page->script("() => Math.round(document.querySelector('".PATIENT_BOTTOM_NAV."').getBoundingClientRect().bottom) === window.innerHeight"))->toBeTrue();

    $sizes = $page->script("() => [...document.querySelectorAll('".PATIENT_BOTTOM_NAV." a')].map((a) => { const box = a.getBoundingClientRect(); return [Math.round(box.width), Math.round(box.height)]; })");
    foreach ($sizes as [$itemWidth, $itemHeight]) {
        expect($itemWidth)->toBeGreaterThanOrEqual(56)->and($itemHeight)->toBeGreaterThanOrEqual(48);
    }
})->with([390, 768]);

it('D-252: bottom nav memakai padding bawah safe-area dan isi halaman diberi ruang setinggi bar ditambah jarak 8px', function () {
    $page = visitFamilyMembersAsPatientAt(390);

    // Aturan CSS yang berlaku pada bar memuat env(safe-area-inset-bottom) (nilai 0 di browser test).
    expect($page->script("() => { const nav = document.querySelector('".PATIENT_BOTTOM_NAV."'); const flat = (rules) => [...rules].flatMap((rule) => [rule, ...(rule.cssRules ? flat(rule.cssRules) : [])]); return [...document.styleSheets].flatMap((sheet) => { try { return flat(sheet.cssRules); } catch { return []; } }).some((rule) => rule.selectorText && nav.matches(rule.selectorText) && (rule.style?.paddingBottom ?? '').includes('safe-area-inset-bottom')); }"))
        ->toBeTrue()
        ->and($page->script("() => getComputedStyle(document.querySelector('main')).paddingBottom"))->toBe('64px');
});

it('DL-49: bottom nav hilang di layar ≥ 1024px (uji 1440px)', function () {
    visitFamilyMembersAsPatientAt(1440)->assertMissing(PATIENT_BOTTOM_NAV);
});
