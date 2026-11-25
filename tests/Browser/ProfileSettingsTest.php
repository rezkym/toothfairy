<?php

use App\Models\User;

it('DL-01: halaman profil tidak menampilkan aksi hapus akun (TRD §3)', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    visit('/settings/profile')
        ->assertNoJavaScriptErrors()
        ->assertSee('Profil')
        ->assertDontSee('Delete account')
        ->assertMissing('[data-test="delete-user-button"]');
});

it('D-29, DL-20: halaman profil tidak punya field email karena kolom users.email sudah dihapus', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    visit('/settings/profile')
        ->assertNoJavaScriptErrors()
        ->assertMissing('input[name="email"]')
        ->assertDontSee('Email address');
});

/**
 * AUTH-05; isi halaman design/06 §6 baris `settings/profile` + teks D-67; kontrak 03-system-design §2.2 (D-66).
 */
function profileUser(): User
{
    $user = User::factory()->withCurrentConsent()->create(['name' => 'Budi Santoso', 'phone' => '6281234567890']);
    test()->actingAs($user);

    return $user;
}

it('AUTH-05, design/06 §6: h1, nama, HP hanya-baca, tombol Ubah nomor HP, tombol Simpan, tanpa email', function () {
    profileUser();

    visit('/settings/profile')
        ->assertNoJavaScriptErrors()
        ->assertScript('document.querySelector("main h1").textContent', 'Profil')
        ->assertSee('Pengaturan akun')
        ->assertSee('Perbarui nama Anda.')
        ->assertSee('Nama lengkap')
        ->assertValue('#name', 'Budi Santoso')
        ->assertSee('Nomor HP')
        ->assertValue('#phone', '0812 3456 7890')
        ->assertAttribute('#phone', 'readonly', '')
        ->assertAttributeMissing('#phone', 'disabled')
        ->assertSeeIn('@update-profile-button', 'Simpan')
        ->assertSeeIn('@change-phone-button', 'Ubah nomor HP')
        ->assertAttribute('@change-phone-button', 'href', '/settings/phone')
        ->assertMissing('input[name="email"]');
});

it('AUTH-05: simpan nama menampilkan toast sukses dan nama tersimpan', function () {
    $user = profileUser();

    visit('/settings/profile')
        ->fill('name', 'Budi Baru')
        ->press('@update-profile-button')
        ->assertPathIs('/settings/profile')
        ->assertSee('Profil Anda berhasil diperbarui.')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->name)->toBe('Budi Baru');
});

it('AUTH-05: nama terlalu panjang menampilkan error di bawah field dengan aria-describedby', function () {
    profileUser();

    visit('/settings/profile')
        ->fill('name', str_repeat('a', 151))
        ->press('@update-profile-button')
        ->assertSeeIn('#name-error', 'Nama lengkap tidak boleh lebih dari 150 karakter.')
        ->assertAttribute('#name', 'aria-invalid', 'true')
        ->assertAttribute('#name', 'aria-describedby', 'name-error')
        ->assertNoJavaScriptErrors();
});

it('08-testing §5A, design/07 §5: alur keyboard nama lalu Enter menyimpan; HP hanya-baca tetap bisa difokus', function () {
    $user = profileUser();

    $page = visit('/settings/profile')->assertNoJavaScriptErrors();

    $page->click('#name')
        ->keys('#name', ['Tab'])
        ->assertScript('document.activeElement.id', 'phone');

    $page->fill('name', 'Lewat Keyboard')
        ->keys('#name', ['Enter'])
        ->assertSee('Profil Anda berhasil diperbarui.');

    expect($user->fresh()->name)->toBe('Lewat Keyboard');
});

it('AUTH-14, design/07 §5: dari HP hanya-baca, Tab berikutnya ke tombol Ubah nomor HP lalu ke Simpan', function () {
    profileUser();

    visit('/settings/profile')
        ->click('#name')
        ->keys('#name', ['Tab'])
        ->keys('#phone', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'change-phone-button')
        ->keys('@change-phone-button', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'update-profile-button');
});

it('NFR-01: halaman profil tidak bergulir horizontal', function () {
    profileUser();

    $page = visit('/settings/profile');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertScript('document.querySelector("'.($width >= 1024 ? 'main h1' : '[data-test=\"app-top-bar\"] h1').'").textContent', 'Profil');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}");
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});

it('D-283, design/04 §2.1: isian hanya-baca Nomor HP berlatar --muted dan teks --foreground, isian Nama yang bisa diubah tidak', function () {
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
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script($measure))->toBe(['phoneBackground' => true, 'phoneColor' => true, 'nameBackground' => false], "lebar {$width}");
    }
});
