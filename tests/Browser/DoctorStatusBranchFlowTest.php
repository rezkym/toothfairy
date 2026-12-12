<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;

/**
 * OPS-07, ACCESS-08; halaman `admin/doctors` bagian B MT-T8.6-07 (D-222, D-229, D-231): menu baris "Menu {nama}" berisi
 * "Ubah cabang praktik" (sheet kotak centang, PUT JSON `branch_ids`) dan "Nonaktifkan"/"Aktifkan kembali" (dialog, PATCH
 * `is_active`), kolom/badge Status. Harapan dari domains/02-access-organization/ui.md §2.2, design/04-components/01-buttons-forms.md §5, design/04-components/02-cards-alerts-badges.md §8.2, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/04-components/05-overlays-feedback.md §1 dan §2, design/04-components/05-overlays-feedback.md §7 dan design/05-ux-writing.md §8.1, design/03-layout-navigation.md §6, design/05-ux-writing.md §4, design/06-accessibility.md §Fokus keyboard,
 * kontrak D-229 (domains/02-access-organization/backend.md §1 dan §3) dan jawaban orchestrator D-231 (a)–(f). Fitur halaman lama tetap di
 * DoctorManagementFlowTest (D-111: file baru, file itu tidak diubah). [D-402] Isi menu, badge, teks sheet, dan penolakan aturan
 * bisnis (jadwal rutin aktif, pendaftaran belum selesai) dipindah ke Vitest (`doctor-table`, `doctor-branches-sheet`,
 * `doctor-status-dialog`, `pages/admin/doctors`) dan Feature (`DoctorBranchManagementTest`, `DoctorStatusManagementTest`).
 */
function dsbSuperadmin(): User
{
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    test()->actingAs($admin);

    return $admin;
}

function dsbDoctor(string $displayName, array $attributes = []): Doctor
{
    return Doctor::factory()->create(['display_name' => $displayName, ...$attributes]);
}

function dsbPage(int $width = 1440): mixed
{
    return visit('/admin/doctors')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function dsbHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

function dsbActiveBranchIds(Doctor $doctor): array
{
    return $doctor->branches()->wherePivot('is_active', true)->orderBy('branches.id')->pluck('branches.id')->all();
}

it('OPS-07, D-222, D-229: centang cabang baru dan lepas cabang lama menyimpan, menampilkan toast, dan chip berubah', function () {
    dsbSuperadmin();
    $first = Branch::factory()->create(['name' => 'Cabang Cempaka']);
    $second = Branch::factory()->create(['name' => 'Cabang Melati']);
    $doctor = dsbDoctor('drg. Heidi Mariska');
    DoctorBranch::factory()->for($doctor)->for($second)->create();

    $page = dsbPage()->click("@doctor-{$doctor->id}-menu")->click('Ubah cabang praktik')
        ->click("@branch-option-{$first->id}")
        ->click("@branch-option-{$second->id}")
        ->press('@save-doctor-branches-button')
        ->assertSee('Cabang praktik drg. Heidi Mariska berhasil disimpan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(dsbActiveBranchIds($doctor))->toBe([$first->id])
        ->and(DoctorBranch::query()->where('doctor_id', $doctor->id)->count())->toBe(2);

    $page->assertSeeIn("@doctor-{$doctor->id}-branches", 'Cabang Cempaka')
        ->assertDontSeeIn("@doctor-{$doctor->id}-branches", 'Cabang Melati')
        ->assertScript('document.activeElement.dataset.test', "doctor-{$doctor->id}-menu");
});

it('OPS-07, D-229, D-231 b: dialog nonaktifkan mengubah badge dan menampilkan toast; aktifkan kembali memulihkannya', function () {
    dsbSuperadmin();
    $doctor = dsbDoctor('drg. Heidi Mariska');

    $page = dsbPage()->click("@doctor-{$doctor->id}-menu")->click('Nonaktifkan')
        ->assertSeeIn('[role="dialog"]', 'Nonaktifkan dokter drg. Heidi Mariska?')
        ->assertSeeIn('[role="dialog"]', 'Dokter ini tidak lagi tampil di jadwal pasien dan tidak dibuatkan sesi baru. Akun dan jadwalnya tetap tersimpan.')
        ->assertSeeIn('@confirm-doctor-status-button', 'Nonaktifkan dokter')
        ->assertSeeIn('@cancel-doctor-status-button', 'Kembali')
        ->assertScript('document.activeElement.dataset.test', 'cancel-doctor-status-button');

    $page->press('@confirm-doctor-status-button')
        ->assertSee('Dokter drg. Heidi Mariska dinonaktifkan.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("[data-test=\"doctor-{$doctor->id}-status\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertScript('document.activeElement.dataset.test', "doctor-{$doctor->id}-menu");
    expect($doctor->refresh()->is_active)->toBeFalse();

    $page->click("@doctor-{$doctor->id}-menu")->click('Aktifkan kembali')
        ->assertSeeIn('[role="dialog"]', 'Aktifkan kembali dokter drg. Heidi Mariska?')
        ->assertSeeIn('[role="dialog"]', 'Dokter ini tampil lagi di jadwal pasien dan sesi baru diterbitkan sesuai jadwalnya.')
        ->press('@confirm-doctor-status-button')
        ->assertSee('Dokter drg. Heidi Mariska diaktifkan kembali.')
        ->assertSeeIn("[data-test=\"doctor-{$doctor->id}-status\"] [data-slot=\"badge\"]", 'Aktif')
        ->assertNoJavaScriptErrors();
    expect($doctor->refresh()->is_active)->toBeTrue();
});

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, D-114: menu, sheet, dan dialog bisa dikerjakan dengan keyboard; fokus kembali ke menu baris dengan cincin fokus', function () {
    dsbSuperadmin();
    $branch = Branch::factory()->create();
    $doctor = dsbDoctor('drg. Heidi Mariska');
    DoctorBranch::factory()->for($doctor)->for($branch)->create();

    $page = dsbPage();
    $page->script("() => document.querySelector('[data-test=\"doctor-{$doctor->id}-menu\"]').focus()");
    $page->keys("@doctor-{$doctor->id}-menu", ['Enter'])->assertSeeIn('[role="menu"]', 'Ubah cabang praktik');
    // keys() memfokuskan elemen sasaran lebih dulu; tekan di body agar fokus tetap di item menu (pola UserAccessManagementFlowTest).
    // Setelah Enter fokus sudah di item pertama, jadi ArrowDown lebih dulu memindahkannya ke "Nonaktifkan" agar Home benar-benar
    // memindahkan fokus kembali ke "Ubah cabang praktik". Bukan ketikan huruf "u" lalu "b": item "Undangan asisten" (MT-T10.5-02,
    // D-249) juga berawalan "U", dan typeahead Radix hanya mengingat ketikan 1 detik sedangkan keys() menekan satu tombol per aksi
    // Playwright; bila mesin sibuk jeda dua ketikan melewati 1 detik dan fokus tertinggal di "Undangan asisten" (D-284, OQ-59).
    // Panah dan Home tanpa jendela waktu; assertScript diulang otomatis.
    $page->keys('html > body', ['ArrowDown'])->assertScript('document.activeElement.textContent', 'Nonaktifkan');
    $page->keys('html > body', ['Home'])->assertScript('document.activeElement.textContent', 'Ubah cabang praktik');
    $page->keys('html > body', ['Enter'])->assertSeeIn('[role="dialog"]', 'Ubah cabang praktik drg. Heidi Mariska');

    for ($i = 0; $i < 8; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "doctor-{$doctor->id}-menu")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys("@doctor-{$doctor->id}-menu", ['Enter']);
    $page->keys('html > body', ['n'])->assertScript('document.activeElement.textContent', 'Nonaktifkan');
    $page->keys('html > body', ['Enter'])->assertSeeIn('[role="dialog"]', 'Nonaktifkan dokter drg. Heidi Mariska?')
        ->assertScript('document.activeElement.dataset.test', 'cancel-doctor-status-button');
    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "doctor-{$doctor->id}-menu")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/04-components/05-overlays-feedback.md §1 dan §2: tanpa scroll horizontal, satu h1, menu bertarget sentuh, status tetap terlihat, sheet dan dialog muat layar di 390/768/1440', function () {
    dsbSuperadmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak']);
    $doctor = dsbDoctor('drg. Nama Tampil Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris', ['late_after_minutes' => 15]);
    DoctorBranch::factory()->for($doctor)->for($branch)->create();

    $page = visit('/admin/doctors');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $touch = $width < 768 ? 44 : 32;

        $page->assertSeeIn("[data-test=\"doctor-{$doctor->id}-status\"] [data-slot=\"badge\"]", 'Aktif')
            ->assertSeeIn("@doctor-{$doctor->id}-assistants", '0')
            ->assertSeeIn("@doctor-{$doctor->id}", '15 menit');
        expect($page->script(dsbHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script("() => document.querySelector('[data-test=\"doctor-{$doctor->id}-menu\"]').offsetHeight"))->toBeGreaterThanOrEqual($touch, "lebar {$width}");
        if ($width < 768) {
            expect($page->script('() => getComputedStyle(document.querySelector("[data-test=\"doctor-table\"] thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"doctor-{$doctor->id}\"]').getBoundingClientRect().height"))->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        $page->click("@doctor-{$doctor->id}-menu")->click('Ubah cabang praktik')->assertPresent('[role="dialog"]');
        expect($page->script(dsbHorizontalScroll()))->toBeFalse("lebar {$width} sheet")
            ->and($page->script('() => document.querySelector(\'[data-test="save-doctor-branches-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width} sheet")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"branch-option-{$branch->id}\"]').closest('div').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width} sheet");
        // assertScript diulang otomatis: sheet dari kanan masih bergeser (animasi) sesaat setelah muncul.
        $page->assertScript('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }', true);
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

        // offsetHeight: dialog masuk dengan zoom-in-95, getBoundingClientRect mengecil selama animasi.
        $page->click("@doctor-{$doctor->id}-menu")->click('Nonaktifkan')->assertPresent('[role="dialog"]');
        expect($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width} dialog")
            ->and($page->script('() => document.querySelector(\'[data-test="confirm-doctor-status-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width} dialog");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});
