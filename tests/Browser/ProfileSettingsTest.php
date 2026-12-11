<?php

use App\Models\User;

/**
 * AUTH-05; isi halaman domains/01-auth-account/ui.md §1 baris `settings/profile.tsx` + teks D-67 dibuktikan Vitest `settings/profile.test.tsx`;
 * simpan nama dan pesan galat dibuktikan Feature `ProfileUpdateTest`. Di sini hanya alur keyboard dan ukuran/warna terhitung.
 */
function profileUser(): User
{
    $user = User::factory()->withCurrentConsent()->create(['name' => 'Budi Santoso', 'phone' => '6281234567890']);
    test()->actingAs($user);

    return $user;
}

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, AUTH-05, AUTH-14: keyboard — nama → HP hanya-baca bisa difokus → Ubah nomor HP → Simpan; Enter di nama menyimpan dengan toast', function () {
    $user = profileUser();

    $page = visit('/settings/profile')->assertNoJavaScriptErrors();

    $page->click('#name')
        ->keys('#name', ['Tab'])
        ->assertScript('document.activeElement.id', 'phone')
        ->keys('#phone', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'change-phone-button')
        ->keys('@change-phone-button', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'update-profile-button');

    $page->fill('name', 'Lewat Keyboard')
        ->keys('#name', ['Enter'])
        ->assertPathIs('/settings/profile')
        ->assertSee('Profil Anda berhasil diperbarui.')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->name)->toBe('Lewat Keyboard');
});

it('NFR-01, D-283, design/04-components/01-buttons-forms.md §3: profil — satu h1 terlihat, tanpa gulir horizontal, isian hanya-baca berlatar --muted dan teks --foreground, isian Nama tidak', function () {
    profileUser();

    $page = visit('/settings/profile');

    // Nilai token dibaca dari kelas utilitas `bg-muted`/`text-foreground` pada elemen contoh, bukan hex tertulis di test.
    $measure = <<<'JS'
        () => {
            const probe = document.createElement('span');
            probe.className = 'bg-muted text-foreground';
            document.body.append(probe);
            const token = getComputedStyle(probe);
            const expected = { background: token.backgroundColor, color: token.color };
            probe.remove();
            const phone = getComputedStyle(document.querySelector('#phone'));
            const name = getComputedStyle(document.querySelector('#name'));

            return {
                phoneBackground: phone.backgroundColor === expected.background,
                phoneColor: phone.color === expected.color,
                nameBackground: name.backgroundColor === expected.background,
            };
        }
        JS;

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSee('Pengaturan akun')
            ->assertScript('document.querySelector("'.($width >= 1024 ? 'main h1' : '[data-test=\"app-top-bar\"] h1').'").textContent', 'Profil');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        expect($page->script($measure))->toBe(['phoneBackground' => true, 'phoneColor' => true, 'nameBackground' => false], "lebar {$width}");
    }
});
