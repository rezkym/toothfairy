<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Treatment;
use App\Models\User;

/**
 * Bank tindakan, halaman `admin/treatments` (domains/06-clinical-records/ui.md §7). Hanya yang tidak bisa dibuktikan Feature
 * atau Vitest (06-testing-pola-browser.md §Kapan Browser dipakai): alur ujung ke ujung, keyboard, dan ukuran terhitung.
 */
/** Teks judul panel muat di kotaknya dan kotak judul tidak bertumpuk dengan kotak tombol tutup. */
const TITLE_CLEARS_CLOSE_BUTTON = <<<'JS'
    (() => {
        const title = document.querySelector('[data-slot="sheet-title"]');
        const close = [...document.querySelectorAll('[role="dialog"] button')].find((button) => button.textContent.trim() === 'Tutup');
        const a = title.getBoundingClientRect();
        const b = close.getBoundingClientRect();

        return title.scrollWidth <= title.clientWidth
            && (a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom);
    })()
    JS;

function treatmentSuperadmin(): void
{
    // Simpanan tindakan mengunci baris klinik, jadi klinik harus sudah ada.
    Clinic::factory()->create();
    test()->actingAs(User::factory()->withCurrentConsent()->create()->assignRole('superadmin'));
}

function treatmentPage(): mixed
{
    return visit('/admin/treatments')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
}

function treatmentHeight(mixed $page, string $testId): int
{
    return $page->script(sprintf('() => Math.round(document.querySelector(\'[data-test="%s"]\').getBoundingClientRect().height)', $testId));
}

it('D-1005: Superadmin menambah tindakan dengan keyboard saja; toast, baris baru, dan fokus kembali ke pemicu', function () {
    treatmentSuperadmin();

    $page = treatmentPage();
    tabUntilFocused($page, 'add-treatment-button')
        ->keys('@add-treatment-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true)
        ->fill('#name', 'Paket papan ketik')
        ->keys('#name', ['Enter'])
        ->assertSee('Tindakan Paket papan ketik berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $treatment = Treatment::query()->sole();
    expect($treatment->name)->toBe('Paket papan ketik')->and($treatment->branch_id)->toBeNull();

    $page->assertSeeIn("@treatment-{$treatment->id}", 'Tambahan Superadmin')
        ->assertScript('document.activeElement.dataset.test', 'add-treatment-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-1002, D-1005: menonaktifkan tindakan bawaan mengubah badge tanpa dialog konfirmasi', function () {
    treatmentSuperadmin();
    $treatment = Treatment::factory()->builtIn()->create(['code' => 'scaling', 'name' => 'Scaling']);

    treatmentPage()
        ->click("@edit-treatment-{$treatment->id}")
        ->assertSee('Nama tindakan bawaan tidak bisa diganti.')
        ->click('#is_active')
        ->press('@save-treatment-button')
        ->assertSee('Tindakan Scaling berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("[data-test=\"treatment-{$treatment->id}\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertNoJavaScriptErrors();

    expect($treatment->refresh()->is_active)->toBeFalse()->and($treatment->name)->toBe('Scaling');
});

it('D-996: Admin dua cabang memilih cabang lalu menyimpan', function () {
    $timur = Branch::factory()->create(['name' => 'Cabang Timur']);
    $barat = Branch::factory()->create(['name' => 'Cabang Barat']);
    $this->actingAs(User::factory()->adminOf($timur, $barat)->withCurrentConsent()->create());

    treatmentPage()
        ->click('@add-treatment-button')
        ->fill('#name', 'Paket barat')
        ->click('#branch_id')
        ->click('[role="option"]:has-text("Cabang Barat")')
        ->press('@save-treatment-button')
        ->assertSee('Tindakan Paket barat berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(Treatment::query()->sole()->branch_id)->toBe($barat->id);
});

it('NFR-01: tanpa gulir mendatar, satu h1, dan ukuran target sentuh di tiga lebar, termasuk panel dengan nama 100 karakter', function () {
    treatmentSuperadmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Dengan Nama Yang Cukup Panjang Untuk Menguji Tata Letak']);
    $treatment = Treatment::factory()->forBranch($branch)->create(['name' => str_repeat('a', 100)]);

    $page = visit('/admin/treatments');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Bank tindakan')
            ->assertPresent("@treatment-{$treatment->id}")
            ->assertScript('[...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length', 1)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
        expect(treatmentHeight($page, 'add-treatment-button'))->toBe($width < 768 ? 44 : 40, "lebar {$width}")
            ->and(treatmentHeight($page, "edit-treatment-{$treatment->id}"))->toBe($width < 768 ? 44 : 32, "lebar {$width}");

        // Judul panel memuat nama 100 karakter tanpa spasi: harus membungkus, tanpa gulir mendatar dan tanpa menimpa tombol tutup.
        $page->click("@edit-treatment-{$treatment->id}")
            ->assertPresent('[role="dialog"]')
            ->assertScript('[...document.querySelectorAll(\'[role="dialog"], [role="dialog"] form > div\')].every((el) => el.scrollWidth <= el.clientWidth)', true)
            ->assertScript(TITLE_CLEARS_CLOSE_BUTTON, true)
            ->keys('[role="dialog"]', ['Escape'])
            ->assertMissing('[role="dialog"]');
    }
});

it('D-1005: di ponsel badge status baris dengan dan tanpa tombol Ubah lurus, dan tombolnya utuh', function () {
    Clinic::factory()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Timur']);
    $builtIn = Treatment::factory()->builtIn()->create(['code' => 'scaling', 'name' => 'Scaling']);
    $own = Treatment::factory()->forBranch($branch)->create(['name' => 'Paket scaling anak', 'sort_order' => 1]);
    $this->actingAs(User::factory()->adminOf($branch)->withCurrentConsent()->create());

    $badgeRight = "Math.round(document.querySelector('[data-test=\"treatment-%d\"] [data-slot=\"badge\"]').getBoundingClientRect().right)";

    visit('/admin/treatments')->resize(390, 844)->refresh()->assertNoJavaScriptErrors()
        ->assertScript(sprintf($badgeRight, $builtIn->id).' - '.sprintf($badgeRight, $own->id), 0)
        ->assertScript(<<<JS
            (() => {
                const button = document.querySelector('[data-test="edit-treatment-{$own->id}"]');
                const box = button.getBoundingClientRect();
                const cell = button.closest('td').getBoundingClientRect();

                return button.scrollWidth <= button.clientWidth && box.left >= cell.left && box.right <= cell.right
                    && cell.right <= button.closest('tr').getBoundingClientRect().right;
            })()
            JS, true);
});

it('D-1005: di ponsel, tanpa baris yang bisa diubah, kolom tombol tidak memakan ruang', function () {
    Clinic::factory()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Timur']);
    $builtIn = Treatment::factory()->builtIn()->create(['code' => 'scaling', 'name' => 'Scaling']);
    $this->actingAs(User::factory()->adminOf($branch)->withCurrentConsent()->create());

    // Jarak antar-kolom grid tetap ada di depan kolom tombol yang kosong; yang diperiksa lebar kolom itu sendiri.
    visit('/admin/treatments')->resize(390, 844)->refresh()->assertNoJavaScriptErrors()
        ->assertMissing("@edit-treatment-{$builtIn->id}")
        ->assertScript(<<<JS
            (() => {
                const row = document.querySelector('[data-test="treatment-{$builtIn->id}"]');
                const style = getComputedStyle(row);
                const contentRight = row.getBoundingClientRect().right - parseFloat(style.paddingRight) - parseFloat(style.columnGap);

                return Math.round(contentRight - row.querySelector('[data-slot="badge"]').getBoundingClientRect().right);
            })()
            JS, 0);
});
