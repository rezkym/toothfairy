<?php

use App\Models\User;

/**
 * 08-testing.md §5A + design/07 §5 (Reflow 1.4.10, Fokus terlihat 2.4.7).
 * Lebar uji wajib 390, 768, 1440px (design/02 §11). Ukuran layar diatur dengan
 * `resize(lebar, tinggi)` Pest Browser (pestphp.com/docs/browser-testing, bagian Element Interactions).
 * Dibuat di MT-T0.9-06 untuk login dan dashboard kosong; diperluas di microtask tiap halaman.
 */
const RESPONSIVE_WIDTHS = [390, 768, 1440];

function documentWiderThanViewport(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/**
 * Fokus dianggap terlihat bila elemen yang sedang fokus punya outline atau cincin (box-shadow).
 */
function focusedElementShowsRing(): string
{
    return <<<'JS'
        () => {
            const element = document.activeElement;
            if (! element || element === document.body) {
                return false;
            }
            const style = getComputedStyle(element);
            const hasOutline = style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0;
            const hasRing = style.boxShadow !== 'none';

            return hasOutline || hasRing;
        }
        JS;
}

it('NFR-01: halaman login tidak bergulir horizontal', function () {
    $page = visit('/login');

    foreach (RESPONSIVE_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}");
    }
});

it('NFR-01: dashboard kosong di kerangka aplikasi tidak bergulir horizontal', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/dashboard');

    foreach (RESPONSIVE_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->assertPresent('[data-test="app-top-bar"]');
        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}");
    }
});

it('NFR-01: fokus keyboard terlihat di halaman login', function () {
    $page = visit('/login');

    foreach (RESPONSIVE_WIDTHS as $width) {
        // refresh() memuat ulang halaman sehingga fokus kembali ke awal sebelum Tab ditekan.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->keys('html > body', 'Tab');

        expect($page->script(focusedElementShowsRing()))->toBeTrue("lebar {$width}");
    }
});

it('NFR-01: fokus keyboard terlihat di kerangka aplikasi', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/dashboard');

    foreach (RESPONSIVE_WIDTHS as $width) {
        // refresh() memuat ulang halaman sehingga fokus kembali ke awal sebelum Tab ditekan.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->assertPresent('[data-test="app-top-bar"]');
        $page->keys('html > body', ['Tab', 'Tab']);

        expect($page->script(focusedElementShowsRing()))->toBeTrue("lebar {$width}")
            ->and($page->script("() => document.activeElement.closest('[data-test=\"app-top-bar\"], [data-sidebar=\"sidebar\"], [data-test=\"content-sheet\"]') !== null"))->toBeTrue("lebar {$width}");
    }
});
