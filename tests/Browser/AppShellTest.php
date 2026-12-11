<?php

use App\Models\User;

/**
 * Harapan diambil dari project_doc/design/03-layout-navigation.md §2 (kerangka desktop ≥1024px),
 * project_doc/design/03-layout-navigation-sidebar.md §2.1 dan project_doc/design/03-layout-navigation.md §3.2 (sheet <1024px), keputusan D-46, dan nilai token
 * project_doc/design/02-design-tokens.md (§2, §4, §9) serta project_doc/design/02-design-tokens-ukuran.md (§7.2, §7.3).
 * [D-402] Isi halaman dibuktikan lapisan bawah: `lang="id"` di Feature `Ui/AppLayoutTest`; isi menu user (`user-menu-content.test.tsx`)
 * dan isi menu sidebar (`app-sidebar-nested.test.tsx`) di Vitest. Di sini hanya ukuran, warna, keyboard/fokus, dan cookie.
 */
function appShellHexOf(string $elementExpression, string $property): string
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

function appShellBox(string $selector, string $property): string
{
    return "() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().{$property})";
}

function appShellStyle(string $selector, string $property): string
{
    return "() => getComputedStyle(document.querySelector('{$selector}')).{$property}";
}

const APP_SHELL_SIDEBAR = '[data-sidebar="sidebar"]';
const APP_SHELL_TOP_BAR = '[data-test="app-top-bar"]';
const APP_SHELL_DASHBOARD_ITEM = '[data-sidebar="menu-button"][data-test="nav-dashboard"]';

function visitDashboardAt(int $width, int $height = 900): mixed
{
    test()->actingAs(User::factory()->withCurrentConsent()->create(['name' => 'Siti Aminah']));

    return visit('/dashboard')->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
}

// Teks top bar (nama klinik satu baris, tanpa "Poli Gigi", nama user; D-278 (3)) dibuktikan Vitest `app-top-bar.test.tsx` [D-402].
it('D-252: top bar desktop 64px berlatar --background (bersama gradien) tanpa garis bawah (design/03-layout-navigation.md §2.2, D-46)', function () {
    $page = visitDashboardAt(1440);

    expect($page->script(appShellBox(APP_SHELL_TOP_BAR, 'height')))->toBe(64)
        ->and($page->script(appShellHexOf("document.querySelector('".APP_SHELL_TOP_BAR."')", 'backgroundColor')))->toBe('#DBE2DA')
        ->and($page->script(appShellStyle(APP_SHELL_TOP_BAR, 'borderBottomWidth')))->toBe('0px');
});

it('D-252: sidebar desktop 248px transparan di atas latar gradien tanpa garis pemisah (design/03-layout-navigation-sidebar.md §2.1)', function () {
    $page = visitDashboardAt(1440);

    expect($page->script(appShellBox(APP_SHELL_SIDEBAR, 'width')))->toBe(248)
        ->and($page->script(appShellStyle(APP_SHELL_SIDEBAR, 'backgroundColor')))->toBe('rgba(0, 0, 0, 0)')
        ->and($page->script(appShellStyle(APP_SHELL_SIDEBAR, 'borderRightWidth')))->toBe('0px')
        ->and($page->script(appShellStyle('[data-slot="sidebar-container"]', 'borderRightWidth')))->toBe('0px');
});

it('D-252: item aktif berbentuk pil berlatar --card dengan bayangan lembut, label 600, tinggi 40px, ikon 18px (design/03-layout-navigation-sidebar.md §2.1, design/02-design-tokens.md §9)', function () {
    $page = visitDashboardAt(1440);
    $item = "document.querySelector('".APP_SHELL_DASHBOARD_ITEM."')";

    expect($page->script(appShellHexOf($item, 'backgroundColor')))->toBe('#FFFFFF')
        ->and($page->script(appShellHexOf($item.".querySelector('svg')", 'color')))->toBe('#1C1C1F')
        ->and($page->script(appShellHexOf($item, 'color')))->toBe('#1C1C1F')
        ->and($page->script("() => getComputedStyle({$item}).fontWeight"))->toBe('600')
        ->and($page->script("() => getComputedStyle({$item}).boxShadow !== 'none'"))->toBeTrue()
        ->and($page->script("() => parseFloat(getComputedStyle({$item}).borderTopLeftRadius) >= {$item}.getBoundingClientRect().height / 2"))->toBeTrue()
        ->and($page->script(appShellBox(APP_SHELL_DASHBOARD_ITEM, 'height')))->toBe(40)
        ->and($page->script("() => Math.round({$item}.querySelector('svg').getBoundingClientRect().width)"))->toBe(18);
});

it('D-16: sidebar diciutkan ke 72px dan dibuka lagi ke 248px dengan keyboard (design/03-layout-navigation-sidebar.md §2.1, D-46)', function () {
    $page = visitDashboardAt(1440);

    $page->keys('[aria-label="Ciutkan menu"]', 'Enter')
        ->assertScript(appShellBox(APP_SHELL_SIDEBAR, 'width'), 72);
    $page->assertPresent('[aria-label="Lebarkan menu"]');

    $page->keys('[aria-label="Lebarkan menu"]', 'Enter')
        ->assertScript(appShellBox(APP_SHELL_SIDEBAR, 'width'), 248);
    $page->assertPresent('[aria-label="Ciutkan menu"]');
});

it('D-16: saat diciutkan setiap ikon menu punya aria-label dan tooltip (design/03-layout-navigation-sidebar.md §2.1)', function () {
    $page = visitDashboardAt(1440);

    $page->keys('[aria-label="Ciutkan menu"]', 'Enter');

    // D-262 [lama: juga aria-label tombol bawah sidebar nav-account-settings dan nav-logout — dihapus atas izin D-254 c].
    $page->assertAttribute(APP_SHELL_DASHBOARD_ITEM, 'aria-label', 'Dashboard')
        ->assertMissing('[data-test="nav-account-settings"]')
        ->assertMissing('[data-test="nav-logout"]');

    $page->hover(APP_SHELL_DASHBOARD_ITEM)
        ->assertSeeIn('[data-slot="tooltip-content"]', 'Dashboard');
});

it('D-16: status ciut disimpan per perangkat (cookie sidebar shadcn) setelah halaman dimuat ulang (design/03-layout-navigation-sidebar.md §2.1)', function () {
    $page = visitDashboardAt(1440);

    $page->keys('[aria-label="Ciutkan menu"]', 'Enter');
    $page->refresh()
        ->assertScript(appShellBox(APP_SHELL_SIDEBAR, 'width'), 72);
});

it('D-252: lembar konten putih radius 28px tanpa border dengan bayangan lembut (design/03-layout-navigation.md §2.3)', function () {
    $page = visitDashboardAt(1440);
    $sheet = "document.querySelector('[data-test=content-sheet]')";

    expect($page->script(appShellHexOf($sheet, 'backgroundColor')))->toBe('#FFFFFF')
        ->and($page->script("() => getComputedStyle({$sheet}).borderTopLeftRadius"))->toBe('28px')
        ->and($page->script("() => getComputedStyle({$sheet}).borderTopWidth"))->toBe('0px')
        ->and($page->script("() => getComputedStyle({$sheet}).boxShadow !== 'none'"))->toBeTrue();
});

it('D-16: di bawah 1024px sidebar menjadi sheet dari kiri 248px, top bar 56px dengan tombol "Buka menu" dan h1 nama halaman (design/03-layout-navigation.md §3.2, D-46)', function () {
    test()->actingAs(User::factory()->withCurrentConsent()->create(['name' => 'Siti Aminah']));

    $page = visit('/dashboard');

    foreach ([390, 768, 1023] as $width) {
        // refresh() memuat ulang halaman sehingga sheet yang terbuka di lebar sebelumnya tertutup lagi.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->assertMissing('[aria-label="Ciutkan menu"]')
            ->assertSeeIn(APP_SHELL_TOP_BAR.' h1', 'Dashboard');

        expect($page->script(appShellBox(APP_SHELL_TOP_BAR, 'height')))->toBe(56, "lebar {$width}")
            ->and($page->script("() => document.querySelectorAll('".APP_SHELL_SIDEBAR."').length"))->toBe(0, "lebar {$width}");

        $page->keys('[aria-label="Buka menu"]', 'Enter');

        $page->assertPresent('[role="dialog"]'.APP_SHELL_SIDEBAR)
            ->assertSeeIn('[role="dialog"]', 'Dashboard')
            // D-262 [lama: assertSeeIn 'Keluar' di sheet — diubah atas izin D-254 c]: "Keluar" hanya lewat menu avatar.
            ->assertDontSeeIn('[role="dialog"]', 'Keluar')
            ->assertScript(appShellBox(APP_SHELL_SIDEBAR, 'width'), 248)
            ->assertScript(appShellBox(APP_SHELL_SIDEBAR, 'left'), 0)
            ->assertScript("() => document.querySelector('[role=dialog] h2')?.textContent", 'Menu');
    }
});

it('D-16: saat sheet dibuka fokus pertama di item menu paling atas, bukan "Keluar" (design/06-accessibility.md §Fokus keyboard, urutan fokus)', function () {
    $page = visitDashboardAt(390);

    $page->keys('[aria-label="Buka menu"]', 'Enter')
        ->assertScript("() => document.activeElement.getAttribute('data-test')", 'nav-dashboard');

    // Escape yang ditekan saat sheet masih beranimasi buka tidak menutupnya; tunggu animasi selesai (bukan jeda tetap).
    $page->assertScript("() => document.querySelector('[role=dialog]').getAnimations().length === 0", true)
        ->keys('[data-test="nav-dashboard"]', 'Escape')
        ->assertScript("() => document.activeElement.getAttribute('aria-label')", 'Buka menu');
});
