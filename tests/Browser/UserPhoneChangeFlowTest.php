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

function phoneFlowPatient(AccountStatus $status): User
{
    $user = User::factory()->create(['name' => 'Budi Pasien', 'phone' => '6281300001111', 'account_status' => $status]);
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

it('D-237 butir 2: galat 422 (nomor tidak sah) tampil di bawah field dan fokus kembali ke kolom nomor', function () {
    phoneFlowAdmin();
    $target = phoneFlowPatient(AccountStatus::Inactive);

    visit('/admin/users')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click("@user-{$target->id}-menu")->click("@user-{$target->id}-change-phone")
        ->fill('#phone', '12345')->fill('#reason', 'Uji')
        ->click('@save-phone-button')
        ->assertSeeIn('#phone-error', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.')
        ->assertScript('document.activeElement.id', 'phone');

    expect($target->refresh()->phone)->toBe('6281300001111');
});

it('D-237 butir 2: akun aktif tidak punya item "Ganti nomor HP"', function () {
    phoneFlowAdmin();
    $target = phoneFlowPatient(AccountStatus::Active);

    visit('/admin/users')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click("@user-{$target->id}-menu")
        ->assertSeeIn('[role="menu"]', 'Nonaktifkan')
        ->assertDontSeeIn('[role="menu"]', 'Ganti nomor HP');
});

it('design/07 §5: sheet Ganti nomor HP tanpa scroll horizontal di 390/768/1440 dan fokus keyboard terlihat pada kolom nomor', function () {
    phoneFlowAdmin();
    $target = phoneFlowPatient(AccountStatus::Inactive);

    foreach ([390, 768, 1440] as $width) {
        $page = visit('/admin/users')->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click("@user-{$target->id}-menu")->click("@user-{$target->id}-change-phone")
            ->assertSee('Ganti nomor HP Budi Pasien')
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    }

    $page->script('() => document.getElementById("phone").focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});
