<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;

/**
 * PK-06, D-627 dan D-628 (domains/02-access-organization/ui.md §2.3 dan §2.2; pola K1 di 06-testing-pola-browser.md): layar yang berubah
 * bagi Admin cabang — sheet "Tambah pengguna" (asisten untuk cabangnya, isian Cabang bila memegang dua cabang) di `admin/users`, dan tombol
 * "Buat undangan" di sheet undangan dokter `admin/doctors`. Isi dan aturan: Feature `AdminBranchAssistantCreationTest`,
 * `AdminBranchAssistantInviteTest`, Vitest `user-sheet.test.tsx`, `doctor-invites-sheet.test.tsx`; di sini keyboard, ukuran 44/40 px, dan layout.
 */
const RIGHTS_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** Dialog paling atas (di atas sheet) terbuka dan animasinya selesai, agar ukuran tidak terbaca saat skala masuk 95%. */
const RIGHTS_TOP_DIALOG_SETTLED = '() => { const dialogs = [...document.querySelectorAll(\'[role="dialog"]\')]; const dialog = dialogs[dialogs.length - 1]; return dialog !== undefined && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

function rightsBox(string $selector, string $property): string
{
    return "() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().{$property})";
}

/** @return array{0: Branch, 1: Branch, 2: Doctor} Admin memegang dua cabang; dokter praktik aktif di keduanya. */
function adminRightsFixture(): array
{
    $clinic = Clinic::factory()->create();
    $a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Lintas']);
    foreach ([$a, $b] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    }
    test()->actingAs(User::factory()->withCurrentConsent()->adminOf($a, $b)->create());

    return [$a, $b, $doctor];
}

it('D-627: Admin dua cabang menambah asisten dengan keyboard — pilih Cabang, simpan, akun tampil di daftar dan tersimpan untuk cabang itu', function () {
    [, $b] = adminRightsFixture();

    $page = visit('/admin/users')->resize(1440, 900)->refresh()
        ->click('@add-user-button')
        ->assertScript(RIGHTS_SHEET_SETTLED)
        ->assertSeeIn('[role="dialog"]', 'Pilih cabang yang Anda kelola.')
        ->fill('#name', 'Asisten Baru')->fill('#phone', '0812 0000 0099')
        ->click('#created_for_branch_id')->click('[role="option"]:has-text("Cabang Beta")')
        ->assertMissing('[data-slot="select-content"]');

    tabUntilFocused($page, 'save-user-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertSee('Pengguna Asisten Baru berhasil ditambahkan.')
        ->assertSee('Asisten Baru')
        ->assertNoJavaScriptErrors();

    expect(User::query()->where('name', 'Asisten Baru')->sole()->created_for_branch_id)->toBe($b->id);
});

it('NFR-01, design/03-layout-navigation.md §6, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: sheet Tambah pengguna Admin tanpa scroll horizontal di 390/768/1440; kontrol 44 px di ponsel dan 40 px mulai tablet; fokus kembali ke tombol', function () {
    adminRightsFixture();
    $page = visit('/admin/users');

    foreach ([390, 768, 1440] as $width) {
        $control = $width < 768 ? 44 : 40;
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} halaman");

        $page->click('@add-user-button')->assertScript(RIGHTS_SHEET_SETTLED)->assertPresent('#created_for_branch_id');
        expect($page->script('() => { const s = document.querySelector(\'[role="dialog"]\'); return s.scrollWidth > s.clientWidth || document.documentElement.scrollWidth > window.innerWidth; }'))->toBeFalse("lebar {$width} sheet")
            ->and($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width} sheet muat layar")
            ->and($page->script(rightsBox('#created_for_branch_id', 'height')))->toBeGreaterThanOrEqual($control, "lebar {$width} cabang")
            ->and($page->script(rightsBox('[data-test="save-user-button"]', 'height')))->toBeGreaterThanOrEqual($control, "lebar {$width} simpan");
        $page->keys('[role="dialog"]', ['Escape'])
            ->assertScript('() => document.querySelector(\'[role="dialog"]\') === null', true)
            ->assertScript('document.activeElement.dataset.test', 'add-user-button');
    }
});

it('D-628: Admin membuat undangan dari sheet undangan dokter — kode tampil sekali, daftar memuat undangan baru, tersimpan di cabang yang dipilih', function () {
    [, $b, $doctor] = adminRightsFixture();

    $page = visit('/admin/doctors')->resize(1440, 900)->refresh()
        ->click("@doctor-{$doctor->id}-menu")->click('Undangan asisten')
        ->assertScript(RIGHTS_SHEET_SETTLED)
        ->assertSeeIn('[role="dialog"]', 'Tidak ada undangan tertunda.');

    tabUntilFocused($page, 'create-doctor-invite-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertPresent('#branch_id')
        ->click('#branch_id')->click('[role="option"]:has-text("Cabang Beta")')
        ->press('@submit-invite-button')
        ->assertPresent('@invite-code')
        ->assertSee('Kode hanya ditampilkan sekali.')
        ->assertNoJavaScriptErrors();

    expect(DoctorAssistantInvite::query()->sole()->branch_id)->toBe($b->id);
});

it('NFR-01, design/03-layout-navigation.md §6, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: sheet undangan dokter dengan tombol Buat undangan dan dialognya tanpa scroll horizontal di 390/768/1440; kontrol 44/40 px', function () {
    [, , $doctor] = adminRightsFixture();
    $page = visit('/admin/doctors');

    foreach ([390, 768, 1440] as $width) {
        $control = $width < 768 ? 44 : 40;
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $page->click("@doctor-{$doctor->id}-menu")->click('Undangan asisten')->assertScript(RIGHTS_SHEET_SETTLED)->assertPresent('@create-doctor-invite-button');
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} sheet")
            ->and($page->script(rightsBox('[data-test="create-doctor-invite-button"]', 'height')))->toBeGreaterThanOrEqual($control, "lebar {$width} tombol");

        // Footer SheetActions (design/04-components/01-buttons-forms.md §11): ponsel bertumpuk dengan "Buat undangan" di atas; mulai 768 px sebaris rata kanan dengan "Kembali" di kirinya.
        $footer = $page->script('() => { const create = document.querySelector(\'[data-test="create-doctor-invite-button"]\').getBoundingClientRect(); const back = document.querySelector(\'[data-test="close-doctor-invites-button"]\').getBoundingClientRect(); const sheet = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return { sameRow: Math.abs(create.top - back.top) < 2, createAbove: create.bottom <= back.top, backLeftOfCreate: back.right <= create.left, createAtRight: Math.round(sheet.right - create.right), label: document.querySelector(\'[data-test="close-doctor-invites-button"]\').textContent }; }');
        expect($footer['label'])->toBe('Kembali', "lebar {$width} label tombol tutup");
        if ($width < 768) {
            expect($footer['createAbove'])->toBeTrue("lebar {$width} tombol utama di atas")->and($footer['sameRow'])->toBeFalse("lebar {$width} tombol bertumpuk");
        } else {
            expect($footer['sameRow'])->toBeTrue("lebar {$width} tombol sebaris")->and($footer['backLeftOfCreate'])->toBeTrue("lebar {$width} Kembali di kiri")
                ->and($footer['createAtRight'])->toBeLessThanOrEqual(24, "lebar {$width} rata kanan");
        }

        $page->click('@create-doctor-invite-button')->assertPresent('#branch_id')->assertScript(RIGHTS_TOP_DIALOG_SETTLED);
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} dialog")
            ->and($page->script(rightsBox('#branch_id', 'height')))->toBeGreaterThanOrEqual($control, "lebar {$width} cabang")
            ->and($page->script(rightsBox('[data-test="submit-invite-button"]', 'height')))->toBeGreaterThanOrEqual($control, "lebar {$width} kirim");
        $page->keys('html > body', ['Escape'])->assertScript('document.querySelectorAll(\'[role="dialog"]\').length', 1)
            ->keys('html > body', ['Escape'])->assertScript('() => document.querySelector(\'[role="dialog"]\') === null', true)
            ->assertScript('document.activeElement.dataset.test', "doctor-{$doctor->id}-menu");
    }
});
