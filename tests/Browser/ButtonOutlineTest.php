<?php

use App\Models\User;

/**
 * DL-57 (b7), design/04-components/01-buttons-forms.md §1: tombol outline berlatar putih (--card #FFFFFF), border --input.
 * Dicek di halaman pemakai komponen bersama (profil, ubah nomor HP) agar halaman lain tetap benar.
 */
function outlineButtonHex(string $selector): string
{
    return <<<JS
        () => {
            const color = getComputedStyle(document.querySelector('{$selector}')).backgroundColor;
            const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            context.fillStyle = color;
            context.fillRect(0, 0, 1, 1);
            const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;

            return '#' + [red, green, blue].map((value) => value.toString(16).padStart(2, '0')).join('').toUpperCase();
        }
        JS;
}

it('DL-57 (b7): tombol outline "Ubah nomor HP" berlatar putih di 390/768/1440', function () {
    test()->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/settings/profile');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script(outlineButtonHex('[data-test="change-phone-button"]')))->toBe('#FFFFFF', "lebar {$width}");
    }
});

it('DL-57 (b7): tombol outline "Batal" di form ubah nomor HP berlatar putih', function () {
    test()->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/settings/profile')
        ->click('@change-phone-button')
        ->fill('password', 'password')
        ->press('@confirm-password-button')
        ->assertPathIs('/settings/phone')
        ->assertNoJavaScriptErrors();

    expect($page->script(outlineButtonHex('[data-test="cancel-phone-button"]')))->toBe('#FFFFFF');
});
