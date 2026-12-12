<?php

use App\Models\User;

/**
 * Pemeriksaan lebar memakai pola K1 (satu `it()`, resize + refresh per lebar; 06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar) [D-111, D-402].
 *
 * Kerangka auth: design/03-layout-navigation.md §Kerangka auth dan keputusan D-47 butir (4) — kartu putih maks 440px di tengah
 * layar mint, merek teks D-46 di atas kartu (tanpa ikon), radius 16px, border, tanpa bayangan,
 * padding 20px (ponsel <768px 16px), h1 24px (ponsel 20px)/600, gutter layar 16px.
 * Nilai warna dari design/02-design-tokens.md §2 dan §4 (D-252: --background #DBE2DA, --card #FFFFFF, --border #EBEBEA).
 *
 * Kerangka pasien ponsel (bottom nav, design/03-layout-navigation.md §3, D-47) dipasang untuk halaman `patient/*` sejak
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

it('D-252, DL-49, D-47, D-281, D-46, D-278 (3) K1: kerangka auth 1440/768/390/360 — latar --background, kartu putih 440px di tengah (ponsel selebar layar − gutter 16px), radius 16px, border --border, tanpa bayangan, padding 20px (ponsel 16px), merek teks di atas kartu tanpa ikon dengan area sentuh ≥44px (<768px) / ≥40px, h1 24px/600 (ponsel 20px), form login di kartu (domains/01-auth-account/ui.md §1)', function () {
    $page = visit('/login');

    foreach ([1440, 768, 390, 360] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent(AUTH_BRAND);

        // Merek teks satu nama (D-46, D-278 (3)) di atas kartu tanpa ikon gambar.
        $page->assertSeeIn(AUTH_BRAND, 'Klinik Gigi Dr. Edrizal')
            ->assertDontSeeIn(AUTH_BRAND, 'Poli Gigi')
            ->assertDontSeeIn(AUTH_BRAND, 'Klinik Dr. Edrizal Anis')
            ->assertMissing(AUTH_BRAND.' svg')
            ->assertMissing(AUTH_BRAND.' img')
            ->assertPresent(AUTH_CARD.' h1')
            ->assertPresent(AUTH_CARD.' form')
            ->assertPresent(AUTH_CARD.' [data-test="login-button"]');

        // Area sentuh tautan merek (D-281) dan tampilan teks tidak berubah.
        expect($page->script(authShellBox(AUTH_BRAND, 'height')))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}: area sentuh merek")
            ->and($page->script("() => { const brand = document.querySelector('".AUTH_BRAND."'); return brand.scrollWidth <= brand.clientWidth; }"))->toBeTrue("lebar {$width}: merek tidak terpotong")
            ->and($page->script(authShellStyle(AUTH_BRAND.' span', 'fontSize')))->toBe('16px', "lebar {$width}: huruf merek")
            ->and($page->script(authShellStyle(AUTH_BRAND.' span', 'fontWeight')))->toBe('600', "lebar {$width}: tebal merek")
            ->and($page->script(authShellBox(AUTH_BRAND, 'bottom')))->toBeLessThanOrEqual($page->script(authShellBox(AUTH_CARD, 'top')), "lebar {$width}: merek di atas kartu");

        if ($width === 360) {
            continue;
        }

        if ($width >= 768) {
            expect($page->script(authShellBox(AUTH_CARD, 'width')))->toBe(440, "lebar {$width}: kartu 440px")
                ->and($page->script(authShellStyle(AUTH_CARD, 'paddingTop')))->toBe('20px', "lebar {$width}: padding kartu");
        }

        if ($width === 1440) {
            expect($page->script(authShellHexOf(AUTH_SHELL, 'backgroundColor')))->toBe('#DBE2DA', "lebar {$width}")
                ->and($page->script(authShellHexOf(AUTH_CARD, 'backgroundColor')))->toBe('#FFFFFF', "lebar {$width}")
                ->and($page->script(authShellStyle(AUTH_CARD, 'borderTopLeftRadius')))->toBe('16px', "lebar {$width}")
                ->and($page->script(authShellStyle(AUTH_CARD, 'borderTopWidth')))->toBe('1px', "lebar {$width}")
                ->and($page->script(authShellHexOf(AUTH_CARD, 'borderTopColor')))->toBe('#EBEBEA', "lebar {$width}")
                ->and(preg_match('/^(none|(rgba\(0, 0, 0, 0\) 0px 0px 0px 0px(, )?)+)$/', $page->script(authShellStyle(AUTH_CARD, 'boxShadow'))))->toBe(1, "lebar {$width}: tanpa bayangan")
                ->and($page->script(authShellStyle(AUTH_CARD, 'paddingLeft')))->toBe('20px', "lebar {$width}")
                ->and($page->script(authShellStyle(AUTH_CARD.' h1', 'fontSize')))->toBe('24px', "lebar {$width}")
                ->and($page->script(authShellStyle(AUTH_CARD.' h1', 'fontWeight')))->toBe('600', "lebar {$width}")
                ->and($page->script("() => document.querySelectorAll('h1').length"))->toBe(1, "lebar {$width}");

            // Kartu di tengah layar; blok merek + kartu berada di tengah tinggi layar.
            $cardCenter = $page->script("() => { const box = document.querySelector('".AUTH_CARD."').getBoundingClientRect(); return box.left + box.width / 2; }");
            expect(abs($cardCenter - 720))->toBeLessThanOrEqual(1, "lebar {$width}: kartu di tengah");

            $verticalOffset = $page->script("() => { const block = document.querySelector('".AUTH_BRAND."').parentElement.getBoundingClientRect(); return Math.abs(block.top - (window.innerHeight - block.bottom)); }");
            expect($verticalOffset)->toBeLessThanOrEqual(1, "lebar {$width}: blok di tengah tinggi layar");
        }

        if ($width === 390) {
            expect($page->script(authShellBox(AUTH_CARD, 'left')))->toBe(16, "lebar {$width}: gutter")
                ->and($page->script(authShellBox(AUTH_CARD, 'width')))->toBe(358, "lebar {$width}: lebar kartu")
                ->and($page->script(authShellStyle(AUTH_CARD, 'paddingTop')))->toBe('16px', "lebar {$width}")
                ->and($page->script(authShellStyle(AUTH_CARD, 'paddingLeft')))->toBe('16px', "lebar {$width}")
                ->and($page->script(authShellStyle(AUTH_CARD.' h1', 'fontSize')))->toBe('20px', "lebar {$width}")
                ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}: tanpa scroll horizontal");
        }
    }
});

const PATIENT_BOTTOM_NAV = '[data-test="patient-bottom-nav"]';

it('DL-49, D-47, D-252 K1: bottom nav pasien — ponsel/tablet tinggi 56px menempel di bawah, lima tujuan, item ≥ 56×48px, item aktif; ponsel memakai padding bawah safe-area dan isi diberi ruang bar + 8px; hilang di ≥ 1024px', function () {
    test()->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create());
    $page = visit('/family-members');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        if ($width >= 1024) {
            $page->assertMissing(PATIENT_BOTTOM_NAV);

            continue;
        }

        $page->assertVisible(PATIENT_BOTTOM_NAV)
            ->assertAttribute(PATIENT_BOTTOM_NAV.' a[href$="/family-members"]', 'aria-current', 'page')
            ->assertAttributeMissing(PATIENT_BOTTOM_NAV.' a[href$="/settings/profile"]', 'aria-current');

        // Urutan design/03-layout-navigation.md §3, lima tujuan (Beranda [D-137], Daftar [D-118 butir 6], Keluarga, Riwayat [D-192 a; harapan lama
        // tanpa Riwayat diubah atas izin D-192 g], Akun).
        expect($page->script("() => [...document.querySelectorAll('".PATIENT_BOTTOM_NAV." a')].map((a) => a.textContent.trim())"))
            ->toBe(['Beranda', 'Daftar', 'Keluarga', 'Riwayat', 'Akun'], "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('".PATIENT_BOTTOM_NAV." ul').getBoundingClientRect().height)"))->toBe(56, "lebar {$width}")
            ->and($page->script("() => getComputedStyle(document.querySelector('".PATIENT_BOTTOM_NAV."')).position"))->toBe('fixed', "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('".PATIENT_BOTTOM_NAV."').getBoundingClientRect().bottom) === window.innerHeight"))->toBeTrue("lebar {$width}");

        $sizes = $page->script("() => [...document.querySelectorAll('".PATIENT_BOTTOM_NAV." a')].map((a) => { const box = a.getBoundingClientRect(); return [Math.round(box.width), Math.round(box.height)]; })");
        foreach ($sizes as [$itemWidth, $itemHeight]) {
            expect($itemWidth)->toBeGreaterThanOrEqual(56, "lebar {$width}")->and($itemHeight)->toBeGreaterThanOrEqual(48, "lebar {$width}");
        }

        if ($width === 390) {
            // Aturan CSS yang berlaku pada bar memuat env(safe-area-inset-bottom) (nilai 0 di browser test).
            expect($page->script("() => { const nav = document.querySelector('".PATIENT_BOTTOM_NAV."'); const flat = (rules) => [...rules].flatMap((rule) => [rule, ...(rule.cssRules ? flat(rule.cssRules) : [])]); return [...document.styleSheets].flatMap((sheet) => { try { return flat(sheet.cssRules); } catch { return []; } }).some((rule) => rule.selectorText && nav.matches(rule.selectorText) && (rule.style?.paddingBottom ?? '').includes('safe-area-inset-bottom')); }"))
                ->toBeTrue("lebar {$width}: safe-area")
                ->and($page->script("() => getComputedStyle(document.querySelector('main')).paddingBottom"))->toBe('64px', "lebar {$width}: ruang isi");
        }
    }
});
