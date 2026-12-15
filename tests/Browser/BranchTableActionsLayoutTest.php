<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;

/**
 * PK-15, domains/02-access-organization/ui.md §2.1, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/03-layout-navigation.md §6,
 * pola K1 di 06-testing-pola-browser.md: dua tombol aksi "Jam buka" dan "Ubah" tidak boleh menyempitkan nama cabang sampai kata terpecah di tengah
 * ("Cabang Utama" menjadi "Cab/ang/Uta/ma") di 390 px; tombol tetap setinggi 44 px (ponsel) atau 32 px (≥ 768 px) dan halaman tanpa gulir samping.
 */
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

it('PK-15, ui.md §2.1: nama cabang pendek tetap utuh per kata dengan dua tombol aksi, tombol 44/32 px, tanpa gulir samping di 390/768/1440', function () {
    $clinic = Clinic::factory()->create();
    $branch = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Utama', 'address' => 'Jl. Sudirman No. 12, Padang', 'timezone' => 'Asia/Jakarta']);
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    test()->actingAs($admin);
    $page = visit('/admin/branches');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertPresent("@opening-hours-branch-{$branch->id}")->assertPresent("@edit-branch-{$branch->id}");

        expect($page->script('() => ('.BRANCH_NAME_WORDS_INTACT.")({$branch->id})"))->toBeTrue("lebar {$width}: kata nama cabang terpecah")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}: ada gulir samping");
        foreach (["opening-hours-branch-{$branch->id}", "edit-branch-{$branch->id}"] as $button) {
            expect($page->script("() => Math.round(document.querySelector('[data-test=\"{$button}\"]').getBoundingClientRect().height)"))
                ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}: {$button}");
        }
    }
});
