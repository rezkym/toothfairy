<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;

/**
 * PK-15, domains/02-access-organization/ui.md §2.1, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/03-layout-navigation.md §6,
 * pola K1 di 06-testing-pola-browser.md: satu menu titik tiga per baris (butir "Ubah" dan "Jam buka", seperti tabel Dokter dan Pengguna) tidak boleh menyempitkan nama cabang
 * sampai kata terpecah di tengah ("Cabang Utama" menjadi "Cab/ang/Uta/ma") di 390 px; pemicu menu tetap setinggi 44 px (ponsel) atau 32 px (≥ 768 px) dan halaman tanpa gulir samping.
 */
const BRANCH_MENU_SETTLED = '() => { const menu = document.querySelector(\'[role="menu"]\'); return menu !== null && menu.getAttribute("data-state") === "open" && menu.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

const BRANCH_NAME_WORDS_INTACT = <<<'JS'
(id) => {
    const text = document.querySelector(`[data-test="branch-${id}"] p`).firstChild;
    let position = 0;

    return text.textContent.split(' ').every((word) => {
        const range = document.createRange();
        range.setStart(text, position);
        range.setEnd(text, position + word.length);
        position += word.length + 1;

        return range.getClientRects().length === 1;
    });
}
JS;

it('PK-15, ui.md §2.1: nama cabang pendek tetap utuh per kata dengan satu menu aksi, pemicu 44/32 px, menu memuat Ubah dan Jam buka, tanpa gulir samping di 390/768/1440', function () {
    $clinic = Clinic::factory()->create();
    $branch = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Utama', 'address' => 'Jl. Sudirman No. 12, Padang', 'timezone' => 'Asia/Jakarta']);
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    test()->actingAs($admin);
    $page = visit('/admin/branches');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertPresent("@branch-{$branch->id}-menu")->assertMissing("@edit-branch-{$branch->id}")
            ->assertAttribute("@branch-{$branch->id}-menu", 'aria-label', 'Menu Cabang Utama');

        expect($page->script('() => ('.BRANCH_NAME_WORDS_INTACT.")({$branch->id})"))->toBeTrue("lebar {$width}: kata nama cabang terpecah")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}: ada gulir samping");
        expect($page->script("() => Math.round(document.querySelector('[data-test=\"branch-{$branch->id}-menu\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}: pemicu menu");

        $page->click("@branch-{$branch->id}-menu")->assertPresent("@edit-branch-{$branch->id}")->assertPresent("@opening-hours-branch-{$branch->id}")
            ->assertSeeIn("@edit-branch-{$branch->id}", 'Ubah')->assertSeeIn("@opening-hours-branch-{$branch->id}", 'Jam buka')
            ->assertScript(BRANCH_MENU_SETTLED);
        expect($page->script("() => Math.round(document.querySelector('[data-test=\"edit-branch-{$branch->id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}: butir menu");
        $page->keys('[role="menu"]', ['Escape'])->assertMissing('[role="menu"]');
    }
});

const BRANCH_BUTTON_POSITION_FRAMES = <<<'JS'
(id) => new Promise((resolve) => {
    const seen = new Set();
    let frames = 0;
    const tick = () => {
        const box = document.querySelector(`[data-test="branch-${id}-menu"]`).getBoundingClientRect();
        seen.add([Math.round(box.x * 10), Math.round(box.y * 10), Math.round(box.width * 10), Math.round(box.height * 10)].join(','));

        if (++frames < 40) {
            requestAnimationFrame(tick);
        } else {
            resolve([...seen]);
        }
    };
    tick();
})
JS;

it('PK-15, design/04-components/03-tables-lists.md §Tabel: pemicu menu aksi tidak bergeser antar frame untuk nama panjang dan alamat sedang di 390/768/1440', function () {
    $clinic = Clinic::factory()->create();
    $branch = Branch::factory()->create([
        'clinic_id' => $clinic->id,
        'name' => str_repeat('Cabang Nama Sangat Panjang ', 2),
        // Alamat sedang (44 huruf): di 768 px tepat di batas dua baris, tempat tombol "Tampilkan selengkapnya" muncul dan hilang.
        'address' => 'Jalan Merdeka Raya Nomor 12 Kota Padang Jala',
        'timezone' => 'Asia/Jakarta',
    ]);
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    test()->actingAs($admin);
    $page = visit('/admin/branches');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("@branch-{$branch->id}-menu");

        expect($page->script('() => ('.BRANCH_BUTTON_POSITION_FRAMES.")({$branch->id})"))->toHaveCount(1, "lebar {$width}: posisi pemicu menu berganti antar frame");
    }
});
