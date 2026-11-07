<?php

use App\Models\ConsentText;
use App\Models\User;

/**
 * TC-06 (browser), AUTH-01, AUTH-15, NFR-02; 08-testing §5A (error di bawah field + aria-describedby);
 * isi halaman design/06 §1 baris `auth/register` + teks D-59.
 */
beforeEach(function () {
    ConsentText::factory()->create([
        'version' => 1,
        'title' => 'Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi',
        'body' => "Dengan membuat akun, saya menyatakan bahwa:\n\n1. **Data yang diberikan.** Isi butir pertama.\n2. Isi butir kedua.",
        'is_active' => true,
    ]);
});

it('TC-06, AUTH-01, AUTH-15: pasien mendaftar dengan nama, nomor HP, password, dan centang persetujuan', function () {
    $page = visit('/register')->assertNoJavaScriptErrors();

    $page->assertSeeIn('[data-test="auth-card"] h1', 'Daftar akun')
        ->assertSee('Isi data berikut untuk membuat akun pasien.')
        ->assertSee('Nama lengkap')
        ->assertSee('Ulangi password')
        ->assertSee('Contoh: 0812 3456 7890')
        ->assertAttribute('#phone', 'inputmode', 'tel')
        ->assertAttribute('#phone', 'autocomplete', 'tel')
        ->assertSee('Saya telah membaca dan menyetujui Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi Poli Gigi Klinik Dr. Edrizal Anis.')
        ->assertButtonDisabled('@register-user-button')
        ->assertSee('Centang persetujuan di atas untuk melanjutkan.')
        ->assertSeeLink('Masuk');

    $page->fill('name', 'Pasien Fiktif')
        ->fill('phone', '0812 3456 7890')
        ->fill('password', 'SandiFiktif!927')
        ->fill('password_confirmation', 'SandiFiktif!927')
        ->click('#consent_accepted')
        ->assertButtonEnabled('@register-user-button')
        ->assertDontSee('Centang persetujuan di atas untuk melanjutkan.')
        ->press('@register-user-button')
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();

    $user = User::query()->sole();
    expect($user->phone)->toBe('6281234567890');
    $this->assertDatabaseCount('consents', 1);
});

it('AUTH-15, design/04 §8.1: link "Baca selengkapnya" membuka dialog teks persetujuan aktif dan Esc menutupnya', function () {
    $page = visit('/register')->assertNoJavaScriptErrors();

    $page->click('Baca selengkapnya')
        ->assertVisible('[role="dialog"]')
        ->assertSeeIn('[role="dialog"]', 'Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi')
        ->assertSeeIn('[role="dialog"]', 'Versi 1')
        ->assertSeeIn('[role="dialog"] ol li strong', 'Data yang diberikan.')
        ->assertSeeIn('[role="dialog"]', 'Kembali')
        ->assertPresent('[role="dialog"] button[type="button"] .sr-only')
        ->assertSeeIn('[role="dialog"] .sr-only', 'Tutup');

    $page->keys('[role="dialog"]', 'Escape')
        ->assertMissing('[role="dialog"]')
        ->assertNotChecked('#consent_accepted');
});

it('08-testing §5A, design/07 §5: error validasi tampil di bawah field dan terhubung aria-describedby', function () {
    User::factory()->create(['phone' => '6281234567890']);

    $page = visit('/register')->assertNoJavaScriptErrors();

    // Kiriman 1: konfirmasi password berbeda (pesan D-58 di field password).
    $page->fill('name', 'Pasien Fiktif')
        ->fill('phone', '0812 3456 7890')
        ->fill('password', 'SandiFiktif!927')
        ->fill('password_confirmation', 'Berbeda!29xx')
        ->click('#consent_accepted')
        ->press('@register-user-button')
        ->assertSeeIn('#password-error', 'Konfirmasi password tidak sama.')
        ->assertPathIs('/register')
        ->assertAttribute('#password', 'aria-invalid', 'true')
        ->assertAttributeContains('#password', 'aria-describedby', 'password-error');

    expect($page->script(errorSitsBelowField('password')))->toBeTrue()
        // design/04 §2.1: setelah submit gagal, fokus pindah ke field error pertama.
        ->and($page->script('() => document.activeElement?.id'))->toBe('password');

    // Kiriman 2: nomor HP sudah dipakai (TC-07).
    $page->fill('password_confirmation', 'SandiFiktif!927')
        ->press('@register-user-button')
        ->assertSeeIn('#phone-error', 'Nomor HP sudah dipakai.')
        ->assertPathIs('/register')
        ->assertAttribute('#phone', 'aria-invalid', 'true')
        ->assertAttributeContains('#phone', 'aria-describedby', 'phone-error')
        ->assertMissing('#password-error');

    expect($page->script(errorSitsBelowField('phone')))->toBeTrue()
        ->and($page->script('() => document.activeElement?.id'))->toBe('phone');

    $this->assertDatabaseCount('users', 1);
});

/**
 * Pesan error berada setelah field-nya di urutan dokumen dan tampil di bawahnya.
 */
function errorSitsBelowField(string $field): string
{
    return <<<JS
        () => {
            const field = document.getElementById('{$field}');
            const error = document.getElementById('{$field}-error');
            return (field.compareDocumentPosition(error) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
                && error.getBoundingClientRect().top >= field.getBoundingClientRect().bottom;
        }
        JS;
}

it('NFR-01, design/07 §5: halaman registrasi tanpa scroll horizontal dan fokus keyboard terlihat', function (int $width) {
    $page = visit('/register')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

    expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse();

    $page->keys('html > body', ['Tab', 'Tab']);

    expect($page->script(<<<'JS'
        () => {
            const element = document.activeElement;
            if (! element || element === document.body) {
                return false;
            }
            const style = getComputedStyle(element);
            return (style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0) || style.boxShadow !== 'none';
        }
        JS))->toBeTrue();
})->with([390, 768, 1440]);
