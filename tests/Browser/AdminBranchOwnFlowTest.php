<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/**
 * MT-T10.4-01, D-242 butir 3a, D-244 (2) dan P2: Admin cabang di `admin/branches` — hanya cabangnya, tanpa "Tambah cabang",
 * form ubah hanya nama dan alamat (zona waktu/status baca-saja), menu Cabang dan Dokter tampil; perubahan tercatat.
 * Cek tampilan 390/768/1440 (design/03 §6, design/04 §8, design/07 §5).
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

it('D-242 (3a): Admin hanya melihat cabangnya, tanpa "Tambah cabang"; menu Cabang tampil dan Dokter tidak', function () {
    [$a, $b] = adminBranchFixture();

    visit('/admin/branches')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="branch-table"]', 'Cabang Alpha')
        ->assertDontSee('Cabang Beta')
        ->assertMissing('[data-test="add-branch-button"]')
        ->assertPresent('[data-sidebar="sidebar"] [data-test="nav-admin-branches"]')
        // MT-T10.4-02, D-242 (3b): Dokter per cabang kini tampil bagi Admin (lama: disembunyikan sementara).
        ->assertPresent('[data-sidebar="sidebar"] [data-test="nav-admin-doctors"]');
});

it('P2: Admin mengubah nama dan alamat lewat sheet terbatas; zona waktu dan status baca-saja; audit tersimpan', function () {
    [$a] = adminBranchFixture();

    visit('/admin/branches')->resize(1440, 900)->refresh()
        ->click("@edit-branch-{$a->id}")
        ->assertSeeIn('[role="dialog"]', 'Ubah cabang Cabang Alpha')
        ->assertMissing('[role="dialog"] #timezone')
        ->assertMissing('[role="dialog"] #is_active')
        ->assertSeeIn('[role="dialog"]', 'Zona waktu dan status cabang hanya dapat diubah Superadmin.')
        ->fill('name', 'Alpha Baru')->fill('address', 'Jl. Baru 9')
        ->press('@save-branch-button')
        ->assertSee('Cabang Alpha Baru berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('[data-test="branch-table"]', 'Alpha Baru')
        ->assertNoJavaScriptErrors();

    expect($a->refresh()->name)->toBe('Alpha Baru')->and(Activity::query()->where('log_name', 'branches')->sole()->description)->toBe('update_branch');
});

it('NFR-01, design/03 §6, design/04 §8, design/07 §5: admin/branches Admin di 390/768/1440 tanpa scroll horizontal, sheet muat layar, tangkapan layar', function () {
    [$a] = adminBranchFixture();
    $page = visit('/admin/branches');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->screenshot(filename: "mt-t10-4-01-branches-{$width}");
        $page->click("@edit-branch-{$a->id}")->assertPresent('[role="dialog"]');
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} sheet");
        $page->assertScript('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }', true);
        $page->screenshot(filename: "mt-t10-4-01-sheet-{$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});
