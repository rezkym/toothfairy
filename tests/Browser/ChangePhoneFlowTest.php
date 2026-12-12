<?php

use App\Models\User;

/**
 * AUTH-14, NFR-01; alur profil → "Ubah nomor HP" → konfirmasi password kit → `settings/phone`
 * (domains/01-auth-account/ui.md §3, alur ubah nomor HP, teks D-69); kontrak domains/01-auth-account/backend.md §1 dan §3 (D-68).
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

it('AUTH-14, D-68: tombol "Ubah nomor HP" → konfirmasi password → nomor valid tersimpan, kembali ke profil dengan toast dan nomor baru hanya-baca', function () {
    $user = phoneUser();

    phoneFormPage()
        ->fill('phone', '0812 3456 7891')
        ->press('@update-phone-button')
        ->assertPathIs('/settings/profile')
        ->assertSee('Nomor HP Anda berhasil diubah.')
        ->assertValue('#phone', '0812 3456 7891')
        ->assertAttribute('#phone', 'readonly', '')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->phone)->toBe('6281234567891');
});

it('AUTH-14, D-49, design/04-components/01-buttons-forms.md §5: format salah menampilkan galat di bawah field, aria-describedby, fokus ke field', function () {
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

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard: keyboard — Tab dari field ke tombol lalu ke Batal, Enter mengirim form', function () {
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
