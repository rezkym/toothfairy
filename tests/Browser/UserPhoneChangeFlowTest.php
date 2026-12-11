<?php

use App\Enums\AccountStatus;
use App\Models\User;

/**
 * MT-T10.7-02 (jalur M11, D-248; D-237 butir 2, D-220 butir 3): menu baris "Ganti nomor HP" di `admin/users` untuk Superadmin pada
 * akun NONAKTIF → sheet → toast + nomor baru di tabel; akun aktif tanpa item itu; 390/768/1440 tanpa scroll horizontal; fokus
 * terlihat. Aturan server: Feature `UserPhoneChangeTest`; isi komponen: Vitest `user-phone-sheet`/`user-phone-menu`.
 */
function phoneFlowAdmin(): User
{
    $admin = User::factory()->withCurrentConsent()->create(['name' => 'Rina Superadmin']);
    $admin->assignRole('superadmin');
    test()->actingAs($admin);

    return $admin;
}

function phoneFlowPatient(AccountStatus $status, string $name = 'Budi Pasien'): User
{
    $user = User::factory()->create(['name' => $name, 'phone' => '6281300001111', 'account_status' => $status]);
    $user->assignRole('patient');

    return $user;
}

it('D-237 butir 2: Superadmin mengganti nomor akun nonaktif lewat menu baris — toast dan nomor baru di tabel', function () {
    phoneFlowAdmin();
    $target = phoneFlowPatient(AccountStatus::Inactive);

    visit('/admin/users')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click("@user-{$target->id}-menu")
        ->assertSeeIn('[role="menu"]', 'Ganti nomor HP')
        ->click('@user-'.$target->id.'-change-phone')
        ->assertSee('Ganti nomor HP Budi Pasien')
        ->assertSee('Jangan menulis NIK, alamat, atau data medis.')
        ->fill('#phone', '0813 0000 2222')
        ->fill('#reason', 'Pasien kehilangan nomor lama')
        ->click('@save-phone-button')
        ->assertSeeIn('[data-sonner-toast]', 'Nomor HP Budi Pasien berhasil diganti.')
        ->assertSeeIn("@user-{$target->id}-phone", '0813 0000 2222');

    expect($target->refresh()->phone)->toBe('6281300002222');
});

/**
 * Wadah gulir isi sheet (ancestor ber-`overflow-y: auto|scroll` dari kolom nomor) tidak bergulir ke samping dan kolom nomor tidak
 * melewati tepi sheet; 06-testing-pola-browser.md §Sheet dan dialog: tanpa gulir samping [D-334]. Satu string JS karena `$page->script()` hanya menerima itu.
 */
const PHONE_SHEET_PROBE = <<<'JS'
() => {
    const field = document.getElementById('phone');
    const sheet = field.closest('[role="dialog"]');
    let scroller = field.parentElement;
    while (scroller !== null && scroller !== sheet && !['auto', 'scroll'].includes(getComputedStyle(scroller).overflowY)) {
        scroller = scroller.parentElement;
    }
    const fieldBox = field.getBoundingClientRect();
    const sheetBox = sheet.getBoundingClientRect();

    return {
        scrollerFound: scroller !== null && scroller !== sheet,
        scrollerScroll: scroller.scrollWidth, scrollerClient: scroller.clientWidth,
        fieldRight: fieldBox.right, sheetRight: sheetBox.right, sheetLeft: sheetBox.left, innerWidth: window.innerWidth,
        documentScrolls: document.documentElement.scrollWidth > window.innerWidth,
    };
}
JS;

const PHONE_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

it('design/06-accessibility.md §Fokus keyboard, 06-testing-pola-browser.md §Sheet dan dialog: tanpa gulir samping: sheet Ganti nomor HP (nama panjang) tanpa gulir samping di dokumen dan wadah isi di 390/768/1440; fokus keyboard terlihat pada kolom nomor', function () {
    phoneFlowAdmin();
    $name = 'Budi Pasien Dengan Nama Yang Panjang Sekali Untuk Menguji Tata Letak Sheet';
    $target = phoneFlowPatient(AccountStatus::Inactive, $name);
    $page = visit('/admin/users');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click("@user-{$target->id}-menu")->click("@user-{$target->id}-change-phone")
            ->assertSee("Ganti nomor HP {$name}")
            ->assertScript(PHONE_SHEET_SETTLED);
        $probe = $page->script('('.PHONE_SHEET_PROBE.')()');

        expect($probe['scrollerFound'])->toBeTrue("lebar {$width}: wadah gulir isi sheet ditemukan")
            ->and($probe['scrollerScroll'])->toBeLessThanOrEqual($probe['scrollerClient'], "lebar {$width}: wadah isi sheet tanpa gulir samping")
            ->and($probe['fieldRight'])->toBeLessThanOrEqual($probe['sheetRight'], "lebar {$width}: kolom nomor di dalam sheet")
            ->and($probe['sheetLeft'])->toBeGreaterThanOrEqual(-0.5, "lebar {$width}: sheet tidak melewati tepi kiri")
            ->and($probe['sheetRight'])->toBeLessThanOrEqual($probe['innerWidth'] + 0.5, "lebar {$width}: sheet tidak melewati tepi kanan")
            ->and($probe['documentScrolls'])->toBeFalse("lebar {$width}: dokumen tanpa gulir samping");
    }

    $page->script('() => document.getElementById("phone").focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});
