<?php

use App\Models\ToothCondition;
use App\Models\User;

/**
 * ODONTO-02, D-12, D-215; halaman `admin/tooth-conditions` (domains/07-odontogram/ui.md §3.9), tabel & daftar design/04-components/03-tables-lists.md §Tabel dan bingkai gulir + design/03-layout-navigation.md §6,
 * sheet design/04-components/05-overlays-feedback.md §2, field design/04-components/01-buttons-forms.md §3, kosong design/04-components/05-overlays-feedback.md §8, fokus D-114, menu design/03-layout-navigation-sidebar.md §2.1.
 * Hanya yang tak bisa dibuktikan Feature/Vitest (06-testing-pola-browser.md §Kapan Browser dipakai, D-111): alur ujung-ke-ujung, ukuran/warna terhitung, keyboard.
 * [D-402] Isi tabel, teks sheet, galat, dan menu dipindah ke Vitest (`pages/admin/tooth-conditions`, `tooth-condition-sheet`,
 * `tooth-condition-table`, `app-sidebar*`) dan Feature `ToothConditionManagementTest`; menu per peran ada di test menu gabungan.
 * Warna terhitung kotak (rgb) tetap di sini karena jsdom tidak menghitung variabel CSS.
 */
const TOOTH_CONDITION_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-tooth-conditions"]';
const TOOTH_CONDITION_AMBER = 'rgb(217, 119, 6)';

function toothConditionAdmin(): User
{
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    test()->actingAs($admin);

    return $admin;
}

function toothConditionPage(int $width = 1440): mixed
{
    return visit('/admin/tooth-conditions')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function toothConditionHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('ODONTO-02, D-215: pratinjau warna di sheet mengikuti isian dan hilang bila nilai tidak sah', function () {
    toothConditionAdmin();

    toothConditionPage()
        ->click('@add-tooth-condition-button')
        ->assertScript('document.querySelectorAll(\'[role="dialog"] [data-test="tooth-condition-swatch"]\').length', 0)
        ->fill('#color', '#d97706')
        ->assertScript('getComputedStyle(document.querySelector(\'[role="dialog"] [data-test="tooth-condition-swatch"]\')).backgroundColor', TOOTH_CONDITION_AMBER)
        ->fill('#color', 'merah')
        ->assertScript('document.querySelectorAll(\'[role="dialog"] [data-test="tooth-condition-swatch"]\').length', 0);
});

it('ODONTO-02, D-12, D-215: tambah kondisi menampilkan toast bernama kondisi, baris baru, dan code otomatis', function () {
    toothConditionAdmin();

    $page = toothConditionPage()
        ->click('@add-tooth-condition-button')
        ->fill('#label', 'Karies Sekunder')
        ->fill('#symbol', 'KSK')
        ->fill('#color', '#0f766e')
        ->press('@save-tooth-condition-button')
        ->assertSee('Kondisi Karies Sekunder berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $condition = ToothCondition::query()->sole();
    expect($condition->code)->toBe('karies_sekunder')->and($condition->label)->toBe('Karies Sekunder')
        ->and($condition->symbol)->toBe('KSK')->and($condition->color)->toBe('#0F766E')->and($condition->is_active)->toBeTrue();

    $page->assertSeeIn("@tooth-condition-{$condition->id}", 'karies_sekunder')
        ->assertSeeIn("@tooth-condition-{$condition->id}", 'Karies Sekunder')
        ->assertSeeIn("@tooth-condition-{$condition->id}", '#0F766E')
        ->assertDontSee('Belum ada kondisi gigi.');
});

it('ODONTO-02, D-12, D-215: ubah kondisi membuka sheet berisi nilai saat ini dan peringatan surut, menyimpan, toast, code tetap', function () {
    toothConditionAdmin();
    $condition = ToothCondition::factory()->create([
        'code' => 'caries', 'label' => 'Karies (berlubang)', 'symbol' => 'KRS', 'color' => '#D97706',
    ]);

    $page = toothConditionPage()
        ->click("@edit-tooth-condition-{$condition->id}")
        ->assertSeeIn('[role="dialog"]', 'Ubah kondisi Karies (berlubang)')
        ->assertSeeIn('[role="dialog"]', 'Perubahan label dan simbol juga tampil pada catatan odontogram lama.')
        ->assertValue('#label', 'Karies (berlubang)')
        ->assertValue('#symbol', 'KRS')
        ->assertValue('#color', '#D97706')
        ->assertAttribute('#is_active', 'aria-checked', 'true')
        ->fill('#label', 'Karies Gigi')
        ->fill('#symbol', '')
        ->fill('#color', '')
        ->press('@save-tooth-condition-button')
        ->assertSee('Kondisi Karies Gigi berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $condition->refresh();
    expect($condition->code)->toBe('caries')->and($condition->label)->toBe('Karies Gigi')
        ->and($condition->symbol)->toBeNull()->and($condition->color)->toBeNull();

    $page->assertSeeIn("@tooth-condition-{$condition->id}", 'Karies Gigi')
        ->assertSeeIn("@tooth-condition-{$condition->id}", 'caries')
        // Dua sel kosong (simbol dan warna) → dua teks; `assertSeeIn` menolak teks ganda (strict mode Playwright).
        ->assertScript("(document.querySelector('[data-test=\"tooth-condition-{$condition->id}\"]').textContent.match(/Belum diatur/g) || []).length", 2);
});

it('ODONTO-02, D-215: kotak centang Kondisi aktif menonaktifkan dan mengaktifkan kembali kondisi tanpa dialog', function () {
    toothConditionAdmin();
    $condition = ToothCondition::factory()->create(['label' => 'Bergilir']);

    toothConditionPage()
        ->click("@edit-tooth-condition-{$condition->id}")
        ->click('#is_active')
        ->assertAttribute('#is_active', 'aria-checked', 'false')
        ->press('@save-tooth-condition-button')
        ->assertSee('Kondisi Bergilir berhasil diperbarui.')
        ->assertSeeIn("[data-test=\"tooth-condition-{$condition->id}\"] [data-slot=\"badge\"]", 'Nonaktif');
    expect($condition->refresh()->is_active)->toBeFalse();

    toothConditionPage()
        ->click("@edit-tooth-condition-{$condition->id}")
        ->assertAttribute('#is_active', 'aria-checked', 'false')
        ->click('#is_active')
        ->press('@save-tooth-condition-button')
        ->assertSeeIn("[data-test=\"tooth-condition-{$condition->id}\"] [data-slot=\"badge\"]", 'Aktif');
    expect($condition->refresh()->is_active)->toBeTrue();
});

it('design/06-accessibility.md §Fokus keyboard: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Ubah', function () {
    toothConditionAdmin();
    $condition = ToothCondition::factory()->create();

    $page = toothConditionPage()
        ->click("@edit-tooth-condition-{$condition->id}")
        ->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 10; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "edit-tooth-condition-{$condition->id}");
});

it('06-testing-pola-browser.md §Keyboard saja, D-114: keyboard — Enter membuka sheet, Enter di field mengirim form, fokus kembali ke pemicu dengan cincin fokus', function () {
    toothConditionAdmin();

    $page = toothConditionPage();
    $page->script('() => document.querySelector(\'[data-test="add-tooth-condition-button"]\').focus()');
    $page->keys('@add-tooth-condition-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true)
        ->fill('#label', 'Papan Ketik')
        ->keys('#label', ['Enter'])
        ->assertSee('Kondisi Papan Ketik berhasil ditambahkan.');

    expect(ToothCondition::query()->where('label', 'Papan Ketik')->exists())->toBeTrue();

    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-tooth-condition-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1: tanpa scroll horizontal, satu h1, kotak warna 16px, target sentuh, daftar dua baris di ponsel', function () {
    toothConditionAdmin();
    $condition = ToothCondition::factory()->create([
        'code' => str_repeat('kode', 10),
        'label' => 'Kondisi Dengan Label Yang Cukup Panjang Sekali Untuk Menguji Tata Letak Halaman',
        'symbol' => 'ABCD', 'color' => '#D97706',
    ]);

    $page = visit('/admin/tooth-conditions');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Kondisi gigi')
            ->assertSeeIn("@tooth-condition-{$condition->id}", 'Kondisi Dengan Label Yang Cukup Panjang')
            ->assertSeeIn("@tooth-condition-{$condition->id}", 'ABCD')
            ->assertSeeIn("@tooth-condition-{$condition->id}", '#D97706')
            ->assertSeeIn("@tooth-condition-{$condition->id}", 'Aktif');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(toothConditionHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="tooth-condition-swatch"]\').getBoundingClientRect().width)'))->toBe(16, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="add-tooth-condition-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"edit-tooth-condition-{$condition->id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");

        if ($width < 768) {
            expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"tooth-condition-{$condition->id}\"]').getBoundingClientRect().height"))
                ->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        $page->click("@edit-tooth-condition-{$condition->id}")->assertPresent('[role="dialog"]');
        expect($page->script(toothConditionHorizontalScroll()))->toBeFalse("lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});

it('ODONTO-02: menu Kondisi gigi di sidebar membuka halaman kondisi gigi', function () {
    toothConditionAdmin();

    visit('/dashboard')->resize(1440, 900)->refresh()
        // D-262: anak muncul setelah induknya dibuka (lama: langsung diklik).
        ->click('[data-sidebar="sidebar"] [data-test="nav-admin-settings-toggle"]')
        ->click(TOOTH_CONDITION_NAV)
        ->assertPathIs('/admin/tooth-conditions')
        ->assertNoJavaScriptErrors();
});
