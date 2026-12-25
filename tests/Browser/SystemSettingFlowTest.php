<?php

use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\SystemSetting;
use App\Models\User;

/**
 * OPS-07, SCHED-07, ACCESS-08/09; halaman `admin/settings` (domains/11-admin-settings/ui.md §2: baris label kiri + panel kanan, seksi "Kuota per cabang" dengan
 * tabel satu baris per cabang dan dialog Ubah kuota / Terapkan ke semua cabang; teks D-109, D-623, D-625), field & galat design/04-components/01-buttons-forms.md §3, §5, §11,
 * menu design/03-layout-navigation-sidebar.md §2.1, fokus design/06-accessibility.md §Fokus keyboard, kontrak domains/11-admin-settings/backend.md §1, §2, §5.
 * [D-402] Teks halaman, pesan galat per jenis, dan menu dipindah ke Vitest (`components/admin/session-quota-section`, `pages/admin/settings`, `app-sidebar*`) dan Feature
 * `SystemSettingManagementTest`; menu per peran ada di test menu gabungan.
 */
const SETTING_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-settings"]';
const SETTING_SECTION = '[data-test="settings-section-session-quota"]';
const QUOTA_DIALOG_SETTLED = '() => { const dialog = document.querySelector(\'[data-test="session-quota-dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** Lebar pembungkus @container tabel kuota, apakah kepala tabel tersembunyi (bentuk kartu), dan judul kolom terlihat yang terlipat jadi dua baris atau lebih (judul "Aksi" hanya untuk pembaca layar, jadi dilewati). */
const QUOTA_TABLE_LAYOUT = '() => { const table = document.querySelector(\'[data-test="session-quota-table"]\'); const wrapper = table.closest(\'.\\\\@container\') ?? table.parentElement; const thead = table.querySelector("thead"); const folded = [...table.querySelectorAll("th")].filter((th) => th.querySelector(".sr-only") === null).filter((th) => { const range = document.createRange(); range.selectNodeContents(th); return range.getClientRects().length > 1; }).map((th) => th.textContent); const nameLines = Math.max(...[...table.querySelectorAll("tbody tr")].map((row) => { const range = document.createRange(); range.selectNodeContents(row.querySelector("td p")); return range.getClientRects().length; })); return { nameLines, containerWidth: Math.round(wrapper.getBoundingClientRect().width), theadHidden: getComputedStyle(thead).position === "absolute", foldedHeads: folded }; }';

/**
 * Per baris tabel kuota: letak keterangan perubahan (elemen `[data-test^="session-quota-updated-"]` di bawah nama cabang, sel yang sama), jumlah baris nama cabang,
 * jumlah baris bagian tanggal-jam di dalam keterangan (dicari lewat pola teks, bukan lewat kelas), dan apakah tombol Ubah tetap satu baris; juga lebar tiap judul kolom
 * dan apakah judul kolom angka terlipat. Hanya bermakna di bentuk tabel (4 kolom: Cabang, Kuota awal, Batas maksimal, Aksi).
 */
const QUOTA_UPDATED_NOTES = '() => { const lines = (range) => { const tops = []; for (const rect of range.getClientRects()) { if (rect.height > 0 && !tops.some((top) => Math.abs(top - rect.top) <= 3)) { tops.push(rect.top); } } return tops.length; }; const table = document.querySelector(\'[data-test="session-quota-table"]\'); const rows = [...table.querySelectorAll("tbody tr")].map((row) => { const note = row.querySelector(\'[data-test^="session-quota-updated-"]\'); const name = row.querySelector("td p"); const nameRange = document.createRange(); nameRange.selectNodeContents(name); const whole = document.createRange(); whole.selectNodeContents(note); const match = note.textContent.match(/\\d{1,2} \\w{3} \\d{4}, \\d{2}\\.\\d{2}/); let dateLines = 0; if (match !== null) { const start = match.index; const end = start + match[0].length; const walker = document.createTreeWalker(note, NodeFilter.SHOW_TEXT); const range = document.createRange(); let offset = 0; let node; while ((node = walker.nextNode()) !== null) { const next = offset + node.length; if (start >= offset && start < next) { range.setStart(node, start - offset); } if (end > offset && end <= next) { range.setEnd(node, end - offset); } offset = next; } dateLines = lines(range); } const button = row.querySelector("button"); const buttonRange = document.createRange(); buttonRange.selectNodeContents(button); const nameBox = name.getBoundingClientRect(); const noteBox = note.getBoundingClientRect(); return { name: name.textContent, text: note.textContent, sameCell: note.closest("td") === name.closest("td"), nameBottom: nameBox.bottom, noteTop: noteBox.top, leftDiff: Math.abs(noteBox.left - nameBox.left), nameLines: lines(nameRange), noteLines: lines(whole), dateLines, buttonLines: lines(buttonRange) }; }); const heads = [...table.querySelectorAll("th")].filter((th) => th.querySelector(".sr-only") === null).map((th) => { const range = document.createRange(); range.selectNodeContents(th); return { text: th.textContent, lines: lines(range), width: th.getBoundingClientRect().width }; }); const wrapper = table.closest(\'.\\\\@container\') ?? table.parentElement; const frame = table.closest(\'[data-slot="table-frame"]\') ?? table; return { containerWidth: Math.round(wrapper.getBoundingClientRect().width), frameScrolls: frame.scrollWidth > frame.clientWidth, theadHidden: getComputedStyle(table.querySelector("thead")).position === "absolute", rows, heads }; }';

/**
 * Letak teks tiap baris tabel kuota di bentuk kartu atau tabel, dicari lewat teks (nama cabang, "Kuota awal", "Batas maksimal", "Diubah …" atau "Belum pernah diubah"),
 * bukan lewat urutan `td`: bagian atas dan tepi kiri tiap teks, tepi kiri dan kanan tombol Ubah, dan tepi bawah serta atas baris.
 */
const QUOTA_TEXT_POSITIONS = '() => { const table = document.querySelector(\'[data-test="session-quota-table"]\'); const find = (row, test) => { const walker = document.createTreeWalker(row, NodeFilter.SHOW_TEXT); let node; while ((node = walker.nextNode()) !== null) { if (node.parentElement.closest("button") === null && test(node.data.trim())) { const range = document.createRange(); range.selectNodeContents(node); const box = range.getBoundingClientRect(); return { top: box.top, bottom: box.bottom, left: box.left }; } } return null; }; return { theadHidden: getComputedStyle(table.querySelector("thead")).position === "absolute", rows: [...table.querySelectorAll("tbody tr")].map((row) => { const box = row.getBoundingClientRect(); const button = row.querySelector("button").getBoundingClientRect(); const name = row.querySelector("td p").textContent; return { name, rowTop: box.top, rowBottom: box.bottom, rowRight: box.right, nameText: find(row, (text) => text === name), initial: find(row, (text) => text.startsWith("Kuota awal")), max: find(row, (text) => text.startsWith("Batas maksimal")), note: find(row, (text) => text.startsWith("Diubah") || text.startsWith("Belum pernah diubah")), buttonLeft: button.left, buttonRight: button.right }; }) }; }';

/** Dua cabang: Alpha (kuota 5/10 tersimpan) dan Beta (tanpa baris, jadi bawaan 5/10); aktor = Superadmin atau Admin cabang Alpha. */
function settingFixture(string $role = 'superadmin'): array
{
    $alpha = Branch::factory()->create(['name' => 'Cabang Alpha']);
    $beta = Branch::factory()->create(['name' => 'Cabang Beta']);
    BranchSessionQuota::factory()->create(['branch_id' => $alpha->id, 'initial_capacity' => 5, 'max_capacity' => 10]);
    $actor = User::factory()->withCurrentConsent()->create(['name' => 'Sari Pengelola']);
    if ($role === 'superadmin') {
        $actor->assignRole('superadmin');
    } else {
        $actor = User::factory()->withCurrentConsent()->adminOf($alpha)->create(['name' => 'Sari Pengelola']);
    }
    test()->actingAs($actor);

    return [$alpha, $beta, $actor];
}

function settingAdmin(): User
{
    return settingFixture()[2];
}

function settingPage(int $width = 1440): mixed
{
    return visit('/admin/settings')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function settingHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

function settingBox(string $selector, string $property): string
{
    return "() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().{$property})";
}

/** Teks sel angka baris tabel kuota (urutan kolom: Cabang, Kuota awal, Batas maksimal, Aksi), tanpa spasi tepi dan tanpa label yang disembunyikan di bentuk tabel; tidak ikut mencocokkan keterangan perubahan di sel Cabang. */
function quotaCellText(Branch $branch, string $column): string
{
    $index = ['initial' => 1, 'max' => 2][$column];

    return "() => document.querySelectorAll('[data-test=\"session-quota-row-{$branch->id}\"] td')[{$index}].innerText.trim()";
}

function quotaNumbersOf(Branch $branch): array
{
    $quota = BranchSessionQuota::query()->where('branch_id', $branch->id)->sole();

    return [$quota->initial_capacity, $quota->max_capacity];
}

it('domains/11-admin-settings/ui.md §2, design/04-components/02-cards-alerts-badges.md §1: ≥768px label di kiri dan panel field di kanan, ponsel bertumpuk (390/768/1440)', function () {
    settingAdmin();

    $page = visit('/admin/settings');

    foreach ([[390, false], [768, true], [1440, true]] as [$width, $sideBySide]) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $left = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-label\"]').getBoundingClientRect().right)");
        $panelLeft = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-panel\"]').getBoundingClientRect().left)");
        $labelBottom = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-label\"]').getBoundingClientRect().bottom)");
        $panelTop = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-panel\"]').getBoundingClientRect().top)");

        if ($sideBySide) {
            expect($panelLeft)->toBeGreaterThanOrEqual($left, "lebar {$width}");
        } else {
            expect($panelTop)->toBeGreaterThanOrEqual($labelBottom, "lebar {$width}");
        }
    }
});

it('OPS-07, SCHED-07, D-623: Superadmin mengubah kuota satu cabang lewat dialog; toast, baris, dan server berubah, cabang lain tidak', function () {
    [$alpha, $beta, $admin] = settingFixture();

    settingPage()
        ->assertSeeIn(SETTING_SECTION, 'Kuota per cabang')
        ->assertSeeIn("@session-quota-row-{$alpha->id}", 'Cabang Alpha')
        ->assertSeeIn("@session-quota-row-{$beta->id}", 'Belum pernah diubah')
        ->click("@edit-session-quota-{$alpha->id}")
        ->assertScript(QUOTA_DIALOG_SETTLED)
        ->assertSeeIn('[role="dialog"]', 'Ubah kuota Cabang Alpha')
        ->fill('#initial_capacity', '7')
        ->fill('#max_capacity', '12')
        ->press('@save-session-quota-button')
        ->assertSee('Kuota Cabang Alpha disimpan.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("@session-quota-row-{$alpha->id}", 'Diubah Sari Pengelola')
        ->assertScript(quotaCellText($alpha, 'initial'), '7')
        ->assertScript(quotaCellText($alpha, 'max'), '12')
        ->assertNoJavaScriptErrors();

    expect(quotaNumbersOf($alpha))->toBe([7, 12])
        ->and(BranchSessionQuota::query()->where('branch_id', $beta->id)->exists())->toBeFalse()
        ->and(BranchSessionQuota::query()->where('branch_id', $alpha->id)->sole()->updated_by_user_id)->toBe($admin->id);
});

it('design/04-components/01-buttons-forms.md §5, D-623: kuota awal 11 dengan batas 10 menampilkan galat di bawah isian dengan aria-invalid, aria-describedby galat lalu bantuan, dan dialog tetap terbuka', function () {
    [$alpha] = settingFixture();

    settingPage()
        ->click("@edit-session-quota-{$alpha->id}")
        ->assertScript(QUOTA_DIALOG_SETTLED)
        ->fill('#initial_capacity', '11')
        ->fill('#max_capacity', '10')
        ->press('@save-session-quota-button')
        ->assertSeeIn('#initial_capacity-error', 'Kuota awal tidak boleh melebihi batas maksimal.')
        ->assertAttribute('#initial_capacity', 'aria-invalid', 'true')
        ->assertAttribute('#initial_capacity', 'aria-describedby', 'initial_capacity-error initial_capacity-help')
        ->assertScript('document.activeElement.id', 'initial_capacity')
        ->assertPresent('[role="dialog"]')
        ->assertDontSee('Kuota Cabang Alpha disimpan.')
        ->assertNoJavaScriptErrors();

    expect(quotaNumbersOf($alpha))->toBe([5, 10]);
});

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard: Superadmin mengubah kuota dengan keyboard saja (Tab ke tombol Ubah, Enter, isi, Tab ke Simpan, Enter), fokus terlihat dan kembali ke pemicu', function () {
    [$alpha] = settingFixture();

    $page = settingPage();
    tabUntilFocused($page, "edit-session-quota-{$alpha->id}");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter'])
        ->assertScript(QUOTA_DIALOG_SETTLED)
        ->assertScript('document.activeElement.id', 'initial_capacity');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('#initial_capacity', ['End', 'Backspace', '6']);
    $page->keys('#initial_capacity', ['Tab'])->assertScript('document.activeElement.id', 'max_capacity');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('#max_capacity', ['End', 'Backspace', 'Backspace', '9']);
    $page->keys('#max_capacity', ['Tab'])->assertScript('document.activeElement.dataset.test', 'save-session-quota-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@save-session-quota-button', ['Enter'])
        ->assertSee('Kuota Cabang Alpha disimpan.')
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "edit-session-quota-{$alpha->id}");

    expect(quotaNumbersOf($alpha))->toBe([6, 9]);
});

it('D-623: Terapkan ke semua cabang mengganti kuota semua cabang dan menampilkan toast', function () {
    [$alpha, $beta] = settingFixture();

    settingPage()
        ->click('@apply-session-quota-all-button')
        ->assertScript(QUOTA_DIALOG_SETTLED)
        ->assertSeeIn('[role="dialog"]', 'Terapkan kuota ke semua cabang')
        ->fill('#initial_capacity', '4')
        ->fill('#max_capacity', '8')
        ->press('@save-session-quota-button')
        ->assertSee('Kuota semua cabang disimpan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(quotaNumbersOf($alpha))->toBe([4, 8])->and(quotaNumbersOf($beta))->toBe([4, 8]);
});

it('D-625, D-891: Admin cabang membuka Pengaturan sistem dari sidebar, hanya melihat kuota cabangnya, mengubahnya dengan keyboard saja, tanpa terapkan ke semua, Masa simpan, dan Kontak bantuan', function () {
    [$alpha, $beta] = settingFixture('admin');

    $page = visit('/dashboard')->resize(1440, 900)->refresh()
        ->assertCount('[data-test="nav-admin-settings-toggle"]', 1)
        ->click(SETTING_NAV)
        ->assertPathIs('/admin/settings')
        ->assertSeeIn(SETTING_SECTION, 'Kuota per cabang')
        ->assertPresent("@session-quota-row-{$alpha->id}")
        ->assertMissing("@session-quota-row-{$beta->id}")
        ->assertMissing('@apply-session-quota-all-button')
        ->assertMissing('[data-test="settings-section-audit-retention"]')
        ->assertMissing('[data-test="settings-section-help-contact"]')
        ->assertNoJavaScriptErrors();

    tabUntilFocused($page, "edit-session-quota-{$alpha->id}");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter'])->assertScript(QUOTA_DIALOG_SETTLED);
    $page->keys('#initial_capacity', ['End', 'Backspace', '8']);
    $page->keys('#initial_capacity', ['Tab']);
    $page->keys('#max_capacity', ['Tab'])->assertScript('document.activeElement.dataset.test', 'save-session-quota-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@save-session-quota-button', ['Enter'])->assertSee('Kuota Cabang Alpha disimpan.');

    expect(quotaNumbersOf($alpha))->toBe([8, 10]);
});

it('NFR-01, design/04-components/01-buttons-forms.md §1, design/03-layout-navigation.md §6: kuota per cabang tanpa scroll horizontal, satu h1, target sentuh sesuai lebar, dialog muat di 390/768/1440', function () {
    [$alpha, , $actor] = settingFixture();
    // Nama identitas yang realistis (dua kata dan kota) agar terlihat bila kolom Cabang tidak diberi ruang utama.
    $alpha->update(['name' => 'Cabang Utama Kota Padang']);
    // Baris yang pernah diubah memuat kalimat "Diubah {nama}, {tanggal jam}" yang panjang dan berebut lebar dengan nama cabang.
    BranchSessionQuota::query()->where('branch_id', $alpha->id)->update(['updated_by_user_id' => $actor->id, 'updated_at' => now()]);

    $page = visit('/admin/settings');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Pengaturan sistem')
            ->assertSeeIn(SETTING_SECTION, 'Kuota per cabang');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(settingHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script(settingBox('[data-test="apply-session-quota-all-button"]', 'height')))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        // Layout container (D-330, design/04-components/04-data-table.md §Layout container): bentuk tabel mengikuti lebar panel (≥ 560 px = tabel, kurang = kartu), dan judul kolom angka tidak terlipat.
        $layout = $page->script(QUOTA_TABLE_LAYOUT);
        expect($layout['theadHidden'])->toBe($layout['containerWidth'] < 560, "lebar {$width}: bentuk tabel tidak mengikuti lebar panel ({$layout['containerWidth']} px)");
        if (! $layout['theadHidden']) {
            expect($layout['foldedHeads'])->toBe([], "lebar {$width}: judul kolom terlipat");
            expect($layout['nameLines'])->toBe(1, "lebar {$width}: nama cabang terlipat di bentuk tabel");
        }

        $page->click("@edit-session-quota-{$alpha->id}")->assertScript(QUOTA_DIALOG_SETTLED);
        expect($page->script(settingHorizontalScroll()))->toBeFalse("lebar {$width} dengan dialog")
            ->and($page->script(settingBox('#initial_capacity', 'height')))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script(settingBox('[data-test="save-session-quota-button"]', 'height')))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        $page->fill('#initial_capacity', '0')->press('@save-session-quota-button')
            ->assertSeeIn('#initial_capacity-error', 'Kuota awal minimal 1.');
        expect($page->script(settingHorizontalScroll()))->toBeFalse("lebar {$width} dengan galat");
        $page->press('@cancel-session-quota-button')->assertMissing('[role="dialog"]');
    }
});

it('D-760, domains/11-admin-settings/ui.md §2, design/04-components/04-data-table.md §Layout container: di 1280 dan 1440 px tabel kuota tanpa scroll horizontal, keterangan perubahan di bawah nama cabang dengan tepi kiri sama, tanggal-jam satu baris, nama cabang paling banyak dua baris, dan kolom Cabang paling lebar (T7, T10)', function () {
    [$alpha, $beta, $actor] = settingFixture();
    $actor->update(['name' => 'Superadmin Demo']);
    $alpha->update(['name' => 'Cabang Utama Kota Padang']);
    $long = User::factory()->withCurrentConsent()->create(['name' => 'Muhammad Rizki Pratama Nugraha Siregar']);
    $third = Branch::factory()->create(['name' => 'Cabang Bukittinggi Aur Kuning Plaza Jam Gadang']);
    $fourth = Branch::factory()->create(['name' => 'Klinik Gigi Dr. Edrizal Anis Cabang Padang Pariaman']);
    BranchSessionQuota::query()->where('branch_id', $alpha->id)->update(['updated_by_user_id' => $actor->id, 'updated_at' => now()]);
    BranchSessionQuota::factory()->create(['branch_id' => $third->id, 'initial_capacity' => 8, 'max_capacity' => 25, 'updated_by_user_id' => $long->id, 'updated_at' => now()]);
    BranchSessionQuota::factory()->create(['branch_id' => $fourth->id, 'initial_capacity' => 7, 'max_capacity' => 12, 'updated_by_user_id' => $long->id, 'updated_at' => now()]);

    $page = visit('/admin/settings');

    foreach ([1280, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $layout = $page->script(QUOTA_UPDATED_NOTES);

        expect($layout['theadHidden'])->toBeFalse("lebar {$width}: panel {$layout['containerWidth']} px harus berbentuk tabel")
            ->and($page->script(settingHorizontalScroll()))->toBeFalse("lebar {$width}: scroll horizontal halaman")
            ->and($layout['frameScrolls'])->toBeFalse("lebar {$width}: scroll horizontal di bingkai tabel")
            ->and(array_column($layout['heads'], 'text'))->toBe(['Cabang', 'Kuota awal', 'Batas maksimal'], "lebar {$width}: kolom tabel");
        foreach (array_filter($layout['heads'], fn ($head) => in_array($head['text'], ['Kuota awal', 'Batas maksimal'], true)) as $head) {
            expect($head['lines'])->toBe(1, "lebar {$width}: judul kolom \"{$head['text']}\" terlipat");
        }
        $widest = max(array_column($layout['heads'], 'width'));
        expect($layout['heads'][0]['width'])->toBe($widest, "lebar {$width}: kolom Cabang bukan kolom terlebar (panel {$layout['containerWidth']} px)");

        foreach ($layout['rows'] as $row) {
            expect($row['buttonLines'])->toBe(1, "lebar {$width}: tombol Ubah terlipat")
                ->and($row['sameCell'])->toBeTrue("lebar {$width}: keterangan \"{$row['text']}\" tidak di sel yang sama dengan {$row['name']}")
                ->and($row['noteTop'])->toBeGreaterThanOrEqual($row['nameBottom'], "lebar {$width}: keterangan {$row['name']} tidak di bawah nama")
                ->and($row['leftDiff'])->toBeLessThanOrEqual(1, "lebar {$width}: tepi kiri keterangan {$row['name']} berbeda {$row['leftDiff']} px dari nama")
                ->and($row['nameLines'])->toBeLessThanOrEqual(2, "lebar {$width}: nama \"{$row['name']}\" {$row['nameLines']} baris (panel {$layout['containerWidth']} px)");
            if (str_contains($row['text'], 'Diubah')) {
                expect($row['dateLines'])->toBe(1, "lebar {$width}: tanggal-jam terpotong di \"{$row['text']}\" (panel {$layout['containerWidth']} px)");
            }
            if (str_contains($row['text'], 'Belum pernah diubah')) {
                expect($row['noteLines'])->toBe(1, "lebar {$width}: Belum pernah diubah lebih dari satu baris");
            }
        }
    }
});

it('D-760, domains/11-admin-settings/ui.md §2, design/03-layout-navigation.md §6: bentuk kartu di 390 dan 768 px berurutan nama, Kuota awal, Batas maksimal, keterangan perubahan, rata kiri dengan tombol Ubah di kanan; di 1440 px tabel dengan keterangan di atas baris berikutnya', function () {
    [$alpha, , $actor] = settingFixture();
    $alpha->update(['name' => 'Klinik Gigi Dr. Edrizal Anis Cabang Padang Pariaman']);
    BranchSessionQuota::query()->where('branch_id', $alpha->id)->update(['updated_by_user_id' => $actor->id, 'updated_at' => now()]);

    $page = visit('/admin/settings');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $layout = $page->script(QUOTA_TEXT_POSITIONS);

        expect($page->script(settingHorizontalScroll()))->toBeFalse("lebar {$width}: scroll horizontal halaman")
            ->and($layout['theadHidden'])->toBe($width < 1024, "lebar {$width}: bentuk kartu atau tabel tidak sesuai");
        foreach ($layout['rows'] as $index => $row) {
            foreach (['nameText', 'initial', 'max', 'note'] as $part) {
                expect($row[$part])->not->toBeNull("lebar {$width}: teks {$part} baris {$row['name']} tidak ditemukan");
            }
            if ($layout['theadHidden']) {
                expect($row['nameText']['top'])->toBeLessThan($row['initial']['top'], "lebar {$width}: nama di atas Kuota awal {$row['name']}")
                    ->and($row['initial']['top'])->toBeLessThan($row['max']['top'], "lebar {$width}: Kuota awal di atas Batas maksimal {$row['name']}")
                    ->and($row['max']['top'])->toBeLessThan($row['note']['top'], "lebar {$width}: Batas maksimal di atas keterangan {$row['name']}")
                    ->and(abs($row['initial']['left'] - $row['nameText']['left']))->toBeLessThanOrEqual(1, "lebar {$width}: Kuota awal tidak rata kiri dengan nama {$row['name']}")
                    ->and(abs($row['max']['left'] - $row['nameText']['left']))->toBeLessThanOrEqual(1, "lebar {$width}: Batas maksimal tidak rata kiri dengan nama {$row['name']}")
                    ->and(abs($row['note']['left'] - $row['nameText']['left']))->toBeLessThanOrEqual(1, "lebar {$width}: keterangan tidak rata kiri dengan nama {$row['name']}")
                    ->and($row['buttonLeft'])->toBeGreaterThan($row['nameText']['left'], "lebar {$width}: tombol Ubah tidak di kanan {$row['name']}")
                    ->and($row['buttonRight'])->toBeLessThanOrEqual($row['rowRight'], "lebar {$width}: tombol Ubah keluar baris {$row['name']}");
            } else {
                expect($row['note']['top'])->toBeGreaterThanOrEqual($row['nameText']['bottom'], "lebar {$width}: keterangan di bawah nama {$row['name']}")
                    ->and($row['note']['bottom'])->toBeLessThanOrEqual($row['rowBottom'], "lebar {$width}: keterangan di dalam baris {$row['name']}");
                if (isset($layout['rows'][$index + 1])) {
                    expect($row['note']['bottom'])->toBeLessThanOrEqual($layout['rows'][$index + 1]['rowTop'], "lebar {$width}: keterangan di atas baris berikutnya {$row['name']}");
                }
            }
        }
    }
});

it('ACCESS-08: menu Pengaturan sistem di sidebar membuka halaman pengaturan', function () {
    settingAdmin();

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click(SETTING_NAV)
        ->assertPathIs('/admin/settings')
        ->assertSeeIn(SETTING_SECTION, 'Kuota per cabang')
        ->assertNoJavaScriptErrors();
});

const HELP_SECTION = '[data-test="settings-section-help-contact"]';
const HELP_PHONE = '#help_contact_phone';
const HELP_HOURS = '#help_contact_hours';

it('D-610, D-613: Kontak bantuan tersimpan dengan toast sukses, nilai tetap tampil, dan tercatat di server', function () {
    $admin = settingAdmin();

    settingPage()
        ->fill(HELP_PHONE, '0751 123456')
        ->fill(HELP_HOURS, 'Senin–Sabtu, 08.00–16.00 WIB.')
        ->press('@save-help-contact-button')
        ->assertSee('Pengaturan berhasil disimpan.')
        ->assertValue(HELP_PHONE, '0751 123456')
        ->assertValue(HELP_HOURS, 'Senin–Sabtu, 08.00–16.00 WIB.')
        ->assertNoJavaScriptErrors();

    expect(SystemSetting::query()->findOrFail('help_contact_phone')->value)->toBe('0751 123456')
        ->and(SystemSetting::query()->findOrFail('help_contact_phone')->updated_by_user_id)->toBe($admin->id);
    settingPage()->assertValue(HELP_PHONE, '0751 123456');
});

it('design/04-components/01-buttons-forms.md §5, D-613: galat kontak bantuan di bawah isian dengan aria-invalid dan fokus ke isian', function () {
    settingAdmin();

    settingPage()
        ->press('@save-help-contact-button')
        ->assertSeeIn('#help_contact_phone-error', 'Isi nomor bantuan klinik.')
        ->assertAttribute(HELP_PHONE, 'aria-invalid', 'true')
        ->assertAttribute(HELP_PHONE, 'aria-describedby', 'help_contact_phone-error help_contact_phone-help')
        ->assertScript('document.activeElement.id', 'help_contact_phone')
        ->assertDontSee('Pengaturan berhasil disimpan.')
        ->assertNoJavaScriptErrors();

    expect(SystemSetting::query()->where('key', 'help_contact_phone')->exists())->toBeFalse();
});

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard: Kontak bantuan diisi dan disimpan dengan keyboard saja, fokus terlihat', function () {
    settingAdmin();

    $page = settingPage();
    tabUntilFocused($page, 'help-contact-phone-field');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(HELP_PHONE, ['0', '7', '5', '1', ' ', '1', '2', '3', '4', '5', '6']);
    $page->keys(HELP_PHONE, ['Tab'])->assertScript('document.activeElement.id', 'help_contact_hours');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(HELP_HOURS, ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'save-help-contact-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@save-help-contact-button', ['Enter'])->assertSee('Pengaturan berhasil disimpan.');

    expect(SystemSetting::query()->findOrFail('help_contact_phone')->value)->toBe('0751 123456');
});

it('NFR-01, domains/11-admin-settings/ui.md §2, §6: Kontak bantuan di 390/768/1440 tanpa scroll horizontal, tinggi kontrol sesuai lebar, tata letak label dan panel sama dengan seksi kuota, galat di bawah isian', function () {
    settingAdmin();

    $page = visit('/admin/settings');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $minimum = $width < 768 ? 44 : 40;
        $page->assertSeeIn(HELP_SECTION, 'Kontak bantuan')->assertSeeIn('@save-help-contact-button', 'Simpan');

        $label = fn (string $section): string => "() => Math.round(document.querySelector('{$section} [data-test=\"settings-section-label\"]').getBoundingClientRect().right)";
        $panel = fn (string $section): string => "() => Math.round(document.querySelector('{$section} [data-test=\"settings-section-panel\"]').getBoundingClientRect().left)";
        $panelTop = fn (string $section): string => "() => Math.round(document.querySelector('{$section} [data-test=\"settings-section-panel\"]').getBoundingClientRect().top)";
        $labelBottom = fn (string $section): string => "() => Math.round(document.querySelector('{$section} [data-test=\"settings-section-label\"]').getBoundingClientRect().bottom)";

        if ($width >= 768) {
            expect($page->script($panel(HELP_SECTION)))->toBeGreaterThanOrEqual($page->script($label(HELP_SECTION)), "lebar {$width}")
                ->and($page->script($panel(HELP_SECTION)))->toBe($page->script($panel(SETTING_SECTION)), "lebar {$width} kolom panel sama dengan seksi kuota");
        } else {
            expect($page->script($panelTop(HELP_SECTION)))->toBeGreaterThanOrEqual($page->script($labelBottom(HELP_SECTION)), "lebar {$width}");
        }
        expect($page->script(settingHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script(settingBox(HELP_PHONE, 'height')))->toBeGreaterThanOrEqual($minimum, "lebar {$width}")
            ->and($page->script(settingBox(HELP_HOURS, 'height')))->toBeGreaterThanOrEqual($minimum, "lebar {$width}")
            ->and($page->script(settingBox('[data-test="save-help-contact-button"]', 'height')))->toBeGreaterThanOrEqual($minimum, "lebar {$width}");

        $page->press('@save-help-contact-button')->assertSeeIn('#help_contact_phone-error', 'Isi nomor bantuan klinik.');
        $page->assertScript("() => document.querySelector('#help_contact_phone-error').getBoundingClientRect().top >= document.querySelector('#help_contact_phone').getBoundingClientRect().bottom", true);
        expect($page->script(settingHorizontalScroll()))->toBeFalse("lebar {$width} dengan galat");
    }
});
