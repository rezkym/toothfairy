<?php

use App\Models\User;
use App\Support\TemporaryPassword;

/**
 * [D-402] Isi halaman (h1, judul, kolom, chip role, badge, login terakhir), isi sheet tambah (label, bantuan, galat ber-aria) dan
 * menu per peran ada di Vitest (`pages/admin/users`, `user-table`, `user-sheet`, `app-sidebar*`) dan Feature; di sini tinggal
 * alur tambah/galat server, keyboard-fokus, dan tata letak.
 * ACCESS-08/09, DL-38; halaman `admin/users` versi awal (domains/02-access-organization/ui.md §2.3, teks D-81): tabel & daftar
 * design/04-components/03-tables-lists.md §Tabel dan bingkai gulir + design/03-layout-navigation.md §6, sheet design/04-components/05-overlays-feedback.md §2, field design/04-components/01-buttons-forms.md §3, menu design/03-layout-navigation-sidebar.md §2.1,
 * kontrak D-80 (domains/02-access-organization/backend.md §1). Cari/filter/paginasi/ubah role/nonaktif diuji di UserAccessManagementFlowTest (D-214), reset password di
 * ManualPasswordResetFlowTest.
 */
function userAdmin(array $attributes = []): User
{
    $admin = User::factory()->withCurrentConsent()->create(['name' => 'Rina Superadmin', ...$attributes]);
    $admin->assignRole('superadmin');
    test()->actingAs($admin);

    return $admin;
}

function userPage(int $width = 1440): mixed
{
    return visit('/admin/users')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function userHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('ACCESS-08, D-80, D-81: tambah pengguna menampilkan toast, baris baru dengan chip Asisten, tanpa password sementara', function () {
    userAdmin();

    $page = userPage()
        ->click('@add-user-button')
        ->fill('#name', 'Sari Anisa')
        ->fill('#phone', '0812 8765 4321')
        ->press('@save-user-button')
        ->assertSee('Pengguna Sari Anisa berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $user = User::query()->where('name', 'Sari Anisa')->sole();
    expect($user->phone)->toBe('6281287654321')->and($user->getRoleNames()->all())->toBe(['assistant']);

    $page->assertSeeIn("@user-{$user->id}", 'Sari Anisa')
        ->assertSeeIn("@user-{$user->id}-phone", '0812 8765 4321')
        ->assertSeeIn("@user-{$user->id}-roles", 'Asisten')
        ->assertSeeIn("@user-{$user->id}-status", 'Aktif')
        ->assertSeeIn("@user-{$user->id}-last-login", 'Belum pernah masuk')
        ->assertDontSee(TemporaryPassword::VALUE);
    expect($page->script('() => document.documentElement.outerHTML.includes('.json_encode(TemporaryPassword::VALUE).')'))->toBeFalse();
});

it('ACCESS-08, D-49: nomor HP yang sudah dipakai ditolak dengan pesan di bawah field Nomor HP', function () {
    userAdmin();
    User::factory()->create(['phone' => '6281234567890']);

    userPage()
        ->click('@add-user-button')
        ->fill('#name', 'Sari Anisa')
        ->fill('#phone', '0812 3456 7890')
        ->press('@save-user-button')
        ->assertSeeIn('#phone-error', 'Nomor HP sudah dipakai.')
        ->assertScript('document.activeElement.id', 'phone');

    expect(User::query()->where('name', 'Sari Anisa')->exists())->toBeFalse();
});

it('design/06-accessibility.md §Fokus keyboard: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Tambah pengguna', function () {
    userAdmin();

    $page = userPage();
    $page->script('() => document.querySelector(\'[data-test="add-user-button"]\').focus()');
    $page->keys('@add-user-button', ['Enter'])->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 8; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-user-button');
});

it('06-testing-pola-browser.md §Keyboard saja: keyboard — Enter di field mengirim form, fokus kembali ke pemicu dengan cincin fokus', function () {
    userAdmin();

    $page = userPage();
    $page->click('@add-user-button')
        ->fill('#name', 'Rani Papan')
        ->fill('#phone', '0812 3456 7891')
        ->keys('#phone', ['Enter'])
        ->assertSee('Pengguna Rani Papan berhasil ditambahkan.');

    expect(User::query()->where('name', 'Rani Papan')->exists())->toBeTrue();

    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-user-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1: tanpa scroll horizontal, satu h1, field tetap terlihat, target sentuh sesuai lebar', function () {
    userAdmin();
    $long = User::factory()->create([
        'name' => 'Nama Pengguna Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris Daftar Pengguna',
        'last_login_at' => '2026-11-07 20:30:00',
    ]);
    $long->assignRole(['doctor', 'assistant', 'admin']);

    $page = visit('/admin/users');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Pengguna')
            ->assertSeeIn("@user-{$long->id}", 'Nama Pengguna Yang Sangat Panjang')
            ->assertSeeIn("@user-{$long->id}-roles", 'Dokter')
            ->assertSeeIn("@user-{$long->id}-last-login", '8 Nov 2026, 03.30');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(userHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="add-user-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        $page->click('@add-user-button')->assertPresent('[role="dialog"]');
        expect($page->script(userHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector("#name").getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
    }
});

it('ACCESS-08: menu Pengguna di sidebar membuka halaman pengguna', function () {
    userAdmin();

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click('[data-sidebar="sidebar"] [data-test="nav-admin-users"]')
        ->assertPathIs('/admin/users')
        ->assertNoJavaScriptErrors();
});
