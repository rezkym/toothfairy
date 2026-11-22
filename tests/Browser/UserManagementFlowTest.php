<?php

use App\Enums\AccountStatus;
use App\Models\User;
use App\Support\TemporaryPassword;

/**
 * ACCESS-08/09, DL-38; halaman `admin/users` versi awal (design/06 §5, teks D-81): tabel & daftar
 * design/04 §7.1 + design/03 §6, sheet design/04 §8.2, field design/04 §2.1, menu design/03 §2.1,
 * kontrak D-80 (03-system-design §2.2). Cari/filter/paginasi/ubah role/nonaktif diuji di UserAccessManagementFlowTest (D-214), reset password di
 * ManualPasswordResetFlowTest.
 */
const USER_SIDEBAR = '[data-sidebar="sidebar"]';
const USER_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-users"]';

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

it('ACCESS-08, D-81: h1, judul halaman, tombol utama, dan kolom tabel pengguna', function () {
    $admin = userAdmin(['phone' => '6281234567890', 'last_login_at' => '2026-11-08 03:04:05']);

    userPage()
        ->assertTitleContains('Pengguna')
        ->assertScript('document.querySelector("main h1").textContent', 'Pengguna')
        ->assertSeeIn('@add-user-button', 'Tambah pengguna')
        ->assertSeeIn('[data-test="user-table"] thead', 'Nama')
        ->assertSeeIn('[data-test="user-table"] thead', 'Nomor HP')
        ->assertSeeIn('[data-test="user-table"] thead', 'Role')
        ->assertSeeIn('[data-test="user-table"] thead', 'Status')
        ->assertSeeIn('[data-test="user-table"] thead', 'Login terakhir')
        ->assertSeeIn("@user-{$admin->id}", 'Rina Superadmin')
        ->assertSeeIn("@user-{$admin->id}-phone", '0812 3456 7890')
        ->assertDontSeeIn("@user-{$admin->id}-phone", '62812')
        ->assertSeeIn("@user-{$admin->id}-roles", 'Superadmin')
        ->assertSeeIn("@user-{$admin->id}-status", 'Aktif')
        ->assertSeeIn("@user-{$admin->id}-last-login", '8 Nov 2026, 10.04');
});

it('ACCESS-08, D-80, D-81: semua akun urut ID dengan chip role berlabel, badge status, dan login terakhir null', function () {
    $admin = userAdmin();
    $patient = User::factory()->create(['name' => 'Budi Pasien', 'phone' => '628111222333', 'account_status' => AccountStatus::Inactive]);
    $patient->assignRole('patient');
    $staff = User::factory()->create(['name' => 'Citra Petugas']);
    $staff->assignRole(['doctor', 'assistant']);
    $plain = User::factory()->create(['name' => 'Dedi Tanpa Role']);

    $page = userPage();

    $page->assertSeeIn("@user-{$patient->id}-roles", 'Pasien')
        ->assertSeeIn("@user-{$patient->id}-status", 'Nonaktif')
        ->assertSeeIn("@user-{$patient->id}-phone", '0811 1222 333')
        ->assertSeeIn("@user-{$patient->id}-last-login", 'Belum pernah masuk')
        ->assertSeeIn("@user-{$staff->id}-roles", 'Asisten')
        ->assertSeeIn("@user-{$staff->id}-roles", 'Dokter')
        ->assertSeeIn("@user-{$plain->id}-roles", '—');
    expect($page->script("() => document.querySelectorAll('[data-test=\"user-{$staff->id}-roles\"] [data-slot=\"badge\"]').length"))->toBe(2)
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="user-table"] tbody tr\')].map((tr) => tr.dataset.test)'))
        ->toBe(["user-{$admin->id}", "user-{$patient->id}", "user-{$staff->id}", "user-{$plain->id}"])
        ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"user-{$patient->id}-status\"] [data-slot=\"badge\"]')).backgroundColor"))
        ->not->toBe($page->script("() => getComputedStyle(document.querySelector('[data-test=\"user-{$admin->id}-status\"] [data-slot=\"badge\"]')).backgroundColor"));
});

it('ACCESS-08, D-81: sheet tambah berisi judul, label field, bantuan, keterangan role Asisten, Simpan + Kembali', function () {
    userAdmin();

    userPage()
        ->click('@add-user-button')
        ->assertSeeIn('[role="dialog"]', 'Tambah pengguna')
        ->assertSeeIn('label[for="name"]', 'Nama lengkap')
        ->assertSeeIn('label[for="phone"]', 'Nomor HP')
        ->assertSeeIn('#phone-help', 'Contoh: 0812 3456 7890')
        ->assertAttribute('#phone', 'inputmode', 'tel')
        ->assertSeeIn('[role="dialog"]', 'Pengguna baru akan berperan sebagai Asisten.')
        ->assertSeeIn('@save-user-button', 'Simpan')
        ->assertSeeIn('@cancel-user-button', 'Kembali')
        ->assertSeeIn('[role="dialog"] button .sr-only', 'Tutup')
        ->assertDontSeeIn('[role="dialog"]', 'Password')
        ->assertDontSeeIn('[role="dialog"]', TemporaryPassword::VALUE);
});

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

it('ACCESS-08, design/04 §2.1: galat tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
    userAdmin();

    userPage()
        ->click('@add-user-button')
        ->press('@save-user-button')
        ->assertSeeIn('#name-error', 'Nama lengkap wajib diisi.')
        ->assertSeeIn('#phone-error', 'Nomor HP wajib diisi.')
        ->assertAttribute('#name', 'aria-invalid', 'true')
        ->assertAttribute('#name', 'aria-describedby', 'name-error')
        ->assertScript('document.getElementById("phone").getAttribute("aria-describedby").split(" ").includes("phone-error")', true)
        ->assertScript('document.getElementById("phone").getAttribute("aria-describedby").split(" ").includes("phone-help")', true)
        ->assertScript('document.activeElement.id', 'name')
        ->assertPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(User::query()->count())->toBe(1);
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

it('design/07 §5: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Tambah pengguna', function () {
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

it('08-testing §5A: keyboard — Enter di field mengirim form, fokus kembali ke pemicu dengan cincin fokus', function () {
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

it('NFR-01, design/03 §6, design/04 §1: tanpa scroll horizontal, satu h1, field tetap terlihat, target sentuh sesuai lebar', function () {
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

it('NFR-01, design/03 §6: di ponsel tabel menjadi daftar dua baris tanpa header terlihat', function () {
    $admin = userAdmin();

    $page = userPage(390);

    expect($page->script('() => getComputedStyle(document.querySelector("[data-test=\"user-table\"] thead")).position'))->toBe('absolute')
        ->and($page->script("() => document.querySelector('[data-test=\"user-{$admin->id}\"]').getBoundingClientRect().height"))
        ->toBeGreaterThanOrEqual(64);
});

it('ACCESS-08, design/03 §2.1, D-81: grup Administrasi berisi Pengguna, Cabang, lalu Dokter, Pengguna aktif di halamannya', function () {
    userAdmin();

    userPage()
        ->assertSeeIn(USER_SIDEBAR, 'Administrasi')
        ->assertSeeIn(USER_NAV, 'Pengguna')
        ->assertCount(USER_NAV, 1)
        ->assertAttribute(USER_NAV, 'href', '/admin/users')
        ->assertAttribute('[data-sidebar="sidebar"] [data-active="true"][data-test^="nav-"]', 'data-test', 'nav-admin-users')
        ->assertSeeIn(USER_SIDEBAR, 'Audit log');

    // D-262 [lama: urutan datar ..., nav-admin-audit-log, nav-admin-whatsapp — diubah atas izin D-254 c]: Dokter anak Cabang;
    // Kondisi gigi, Teks persetujuan, WhatsApp anak Pengaturan sistem; Audit log item tingkat atas terakhir. Induk yang tertutup dibuka dulu.
    $adminPage = visit('/admin/users')->resize(1440, 900)->refresh();
    $adminPage->script('() => document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test$="-toggle"][aria-expanded="false"]\').forEach((button) => button.click())');
    $order = $adminPage->script('() => [...document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test^="nav-admin-"]\')].map((el) => el.dataset.test).filter((id) => !id.endsWith("-toggle"))');
    expect($order)->toBe(['nav-admin-users', 'nav-admin-branches', 'nav-admin-doctors', 'nav-admin-settings', 'nav-admin-tooth-conditions', 'nav-admin-consent-texts', 'nav-admin-whatsapp', 'nav-admin-audit-log']);
});

it('ACCESS-08: menu Pengguna di sidebar membuka halaman pengguna', function () {
    userAdmin();

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click(USER_NAV)
        ->assertPathIs('/admin/users')
        ->assertNoJavaScriptErrors();
});

it('ACCESS-08, ACCESS-09, D-81: menu Pengguna tampil hanya bila izin users.manage dimiliki', function (string $role, bool $explicitPermission, bool $visible) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);

    if ($explicitPermission) {
        $user->givePermissionTo('users.manage');
    }

    $this->actingAs($user);
    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    if ($visible) {
        $page->assertSeeIn(USER_NAV, 'Pengguna')->assertMissing('[data-sidebar="sidebar"] [data-test="nav-admin-branches"]');
    } else {
        $page->assertMissing(USER_NAV);
    }
})->with([
    'pasien' => ['patient', false, false],
    'asisten' => ['assistant', false, false],
    'dokter' => ['doctor', false, false],
    'admin tanpa izin' => ['admin', false, false],
    // D-244 (3): Admin tanpa cabang ditolak gerbang, izin props kosong → menu tidak tampil walau diberi izin eksplisit.
    'admin berizin eksplisit' => ['admin', true, false],
]);
