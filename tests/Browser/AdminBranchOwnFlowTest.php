<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/**
 * MT-T10.4-01, D-244 (2), P2 dan D-628: Admin cabang di `admin/branches` — form ubah nama, alamat, nomor kontak, zona waktu, dan status
 * cabangnya (sheet sama dengan Superadmin); perubahan tercatat. [D-402] Isi halaman (hanya cabangnya, tanpa "Tambah cabang", menu Cabang dan Dokter) dipindah ke Feature
 * `AdminBranchOwnManagementTest`, Vitest `pages/admin/branches.test.tsx` dan `app-sidebar.test.tsx`.
 * Cek tampilan 390/768/1440 (design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §2, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh).
 */
function adminBranchFixture(): array
{
    $clinic = Clinic::factory()->create();
    $a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'address' => 'Jl. Alpha 1']);
    $b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $admin = User::factory()->withCurrentConsent()->adminOf($a)->create();
    test()->actingAs($admin);

    return [$a, $b, $admin];
}

it('P2, D-628: Admin mengubah nama dan alamat lewat sheet; zona waktu dan status tampil sebagai isian; audit tersimpan', function () {
    [$a] = adminBranchFixture();

    visit('/admin/branches')->resize(1440, 900)->refresh()
        ->click("@branch-{$a->id}-menu")->click("@edit-branch-{$a->id}")
        ->assertSeeIn('[role="dialog"]', 'Ubah cabang Cabang Alpha')
        ->assertPresent('[role="dialog"] #timezone')
        ->assertPresent('[role="dialog"] #is_active')
        ->assertDontSeeIn('[role="dialog"]', 'hanya dapat diubah Superadmin')
        ->fill('name', 'Alpha Baru')->fill('address', 'Jl. Baru 9')
        ->press('@save-branch-button')
        ->assertSee('Cabang Alpha Baru berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('[data-test="branch-table"]', 'Alpha Baru')
        ->assertNoJavaScriptErrors();

    expect($a->refresh()->name)->toBe('Alpha Baru')->and(Activity::query()->where('log_name', 'branches')->sole()->description)->toBe('update_branch');
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §2, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: admin/branches Admin di 390/768/1440 tanpa scroll horizontal, sheet muat layar', function () {
    [$a] = adminBranchFixture();
    $page = visit('/admin/branches');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->click("@branch-{$a->id}-menu")->click("@edit-branch-{$a->id}")->assertPresent('[role="dialog"]');
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} sheet");
        $page->assertScript('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }', true);
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});

it('PK-44.7, D-611: Admin cabang mengisi Nomor kontak cabangnya lewat sheet ubah; audit tanpa nomor', function () {
    [$a] = adminBranchFixture();

    visit('/admin/branches')->resize(1440, 900)->refresh()
        ->click("@branch-{$a->id}-menu")->click("@edit-branch-{$a->id}")
        ->assertPresent('[role="dialog"] #contact_phone')
        ->fill('#contact_phone', '0751 111222')
        ->press('@save-branch-button')
        ->assertSee('Cabang Cabang Alpha berhasil diperbarui.')
        ->assertNoJavaScriptErrors();

    expect($a->refresh()->contact_phone)->toBe('0751 111222');
    $log = Activity::query()->where('log_name', 'branches')->sole();
    expect($log->properties->get('contact_phone_changed'))->toBeTrue()->and(json_encode($log->properties))->not->toContain('111222');
});

it('PK-44.7, 06-testing-pola-browser.md §Sheet dan dialog: Nomor kontak cabang di sheet Admin cabang tanpa gulir samping di 390', function () {
    [$a] = adminBranchFixture();
    $a->update(['contact_phone' => '+62 751 123456']);
    $page = visit('/admin/branches')->resize(390, 900)->refresh()->assertNoJavaScriptErrors();

    $page->click("@branch-{$a->id}-menu")->click("@edit-branch-{$a->id}")->assertPresent('[role="dialog"] #contact_phone');
    $page->assertScript(<<<'JS'
() => {
    const sheet = document.querySelector('[role="dialog"]');
    const field = document.querySelector('[role="dialog"] #contact_phone').getBoundingClientRect();

    return sheet.scrollWidth <= sheet.clientWidth && field.right <= sheet.getBoundingClientRect().right
        && document.documentElement.scrollWidth <= window.innerWidth;
}
JS, true);
});
