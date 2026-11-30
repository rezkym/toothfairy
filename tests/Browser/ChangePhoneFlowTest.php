<?php

use App\Models\User;

/**
 * AUTH-14, NFR-01; alur profil → "Ubah nomor HP" → konfirmasi password kit → `settings/phone`
 * (design/06 §6 baris alur ubah nomor HP, teks D-69); kontrak 03-system-design §2.2 (D-68).
 */
function phoneUser(array $attributes = []): User
{
    $user = User::factory()->withCurrentConsent()->create(['phone' => '6281234567890', ...$attributes]);
    test()->actingAs($user);

    return $user;
}

/** Dari profil sampai form ubah nomor: klik tombol, konfirmasi password kit. */
function phoneFormPage()
{
    return visit('/settings/profile')
        ->click('@change-phone-button')
        ->assertPathIs('/user/confirm-password')
        ->fill('password', 'password')
        ->press('@confirm-password-button')
        ->assertPathIs('/settings/phone');
}

it('AUTH-14, D-68: tombol "Ubah nomor HP" membuka konfirmasi password sebelum form', function () {
    phoneUser();

    visit('/settings/profile')
        ->assertSeeIn('@change-phone-button', 'Ubah nomor HP')
        ->click('@change-phone-button')
        ->assertPathIs('/user/confirm-password')
        ->assertSee('Konfirmasi password')
        ->assertNoJavaScriptErrors();
});

it('AUTH-14, D-69: form berisi h1, nomor awal, bantuan contoh, tombol utama, dan link Batal', function () {
    phoneUser();

    phoneFormPage()
        ->assertNoJavaScriptErrors()
        ->assertTitleContains('Ubah nomor HP')
        ->assertScript('document.querySelector("main h1").textContent', 'Ubah nomor HP')
        ->assertSee('Masukkan nomor HP baru Anda.')
        ->assertSeeIn('label[for="phone"]', 'Nomor HP')
        ->assertValue('#phone', '0812 3456 7890')
        ->assertAttribute('#phone', 'type', 'tel')
        ->assertAttribute('#phone', 'inputmode', 'tel')
        ->assertAttribute('#phone', 'autocomplete', 'tel')
        ->assertAttributeMissing('#phone', 'placeholder')
        ->assertAttribute('#phone', 'aria-describedby', 'phone-help')
        ->assertSeeIn('#phone-help', 'Contoh: 0812 3456 7890')
        ->assertSeeIn('@update-phone-button', 'Simpan nomor HP')
        ->assertSeeIn('@cancel-phone-button', 'Batal')
        ->assertAttribute('@cancel-phone-button', 'href', '/settings/profile');
});

it('AUTH-14, D-68: nomor valid tersimpan, kembali ke profil dengan toast dan nomor baru', function () {
    $user = phoneUser();

    phoneFormPage()
        ->fill('phone', '0812 3456 7891')
        ->press('@update-phone-button')
        ->assertPathIs('/settings/profile')
        ->assertSee('Nomor HP Anda berhasil diubah.')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->phone)->toBe('6281234567891');
});

it('AUTH-14, D-68: nomor yang tersimpan tampil di kolom hanya-baca profil', function () {
    $user = phoneUser();

    $page = phoneFormPage()
        ->fill('phone', '0812 3456 7891')
        ->press('@update-phone-button')
        ->assertPathIs('/settings/profile');

    $page->assertValue('#phone', '0812 3456 7891')->assertAttribute('#phone', 'readonly', '');
});

it('AUTH-14, D-49, design/04 §2.1: format salah menampilkan galat di bawah field, aria-describedby, fokus ke field', function () {
    $user = phoneUser();

    phoneFormPage()
        ->fill('phone', 'abc')
        ->press('@update-phone-button')
        ->assertPathIs('/settings/phone')
        ->assertSeeIn('#phone-error', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.')
        ->assertAttribute('#phone', 'aria-invalid', 'true')
        ->assertAttribute('#phone', 'aria-describedby', 'phone-error phone-help')
        ->assertScript('document.activeElement.id', 'phone')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->phone)->toBe('6281234567890');
});

it('AUTH-14, D-68: nomor milik akun lain ditolak dengan galat di bawah field', function () {
    User::factory()->create(['phone' => '6281234567899']);
    $user = phoneUser();

    phoneFormPage()
        ->fill('phone', '0812 3456 7899')
        ->press('@update-phone-button')
        ->assertSeeIn('#phone-error', 'Nomor HP sudah dipakai.')
        ->assertAttribute('#phone', 'aria-describedby', 'phone-error phone-help')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->phone)->toBe('6281234567890');
});

it('AUTH-14: link Batal kembali ke profil tanpa mengubah nomor', function () {
    $user = phoneUser();

    phoneFormPage()
        ->fill('phone', '0812 3456 7891')
        ->click('@cancel-phone-button')
        ->assertPathIs('/settings/profile')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->phone)->toBe('6281234567890');
});

it('08-testing §5A, design/07 §5: keyboard — Tab dari field ke tombol lalu ke Batal, Enter mengirim form', function () {
    $user = phoneUser();

    $page = phoneFormPage()->click('#phone')->keys('#phone', ['Tab']);

    $page->assertScript('document.activeElement.dataset.test', 'update-phone-button')
        ->keys('@update-phone-button', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'cancel-phone-button');

    $page->fill('phone', '0812 3456 7892')
        ->keys('#phone', ['Enter'])
        ->assertPathIs('/settings/profile')
        ->assertSee('Nomor HP Anda berhasil diubah.');

    expect($user->fresh()->phone)->toBe('6281234567892');
});

it('NFR-01: form ubah nomor HP tidak bergulir horizontal', function () {
    phoneUser();

    $page = phoneFormPage();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertScript('document.querySelector("'.($width >= 1024 ? 'main h1' : '[data-test=\"app-top-bar\"] h1').'").textContent', 'Ubah nomor HP');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
