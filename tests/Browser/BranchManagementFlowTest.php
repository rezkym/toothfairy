<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;

/**
 * SCHED-01, OPS-07, ACCESS-08/09; halaman `admin/branches` (design/06 §5, teks D-77), tabel & daftar
 * design/04 §7.1 + design/03 §6, sheet design/04 §8.2, field design/04 §2.1, menu design/03 §2.1,
 * kontrak D-76 (03-system-design §2.2).
 */
const BRANCH_SIDEBAR = '[data-sidebar="sidebar"]';
const BRANCH_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-branches"]';

function branchAdmin(): User
{
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    test()->actingAs($admin);

    return $admin;
}

function branchPage(int $width = 1440): mixed
{
    return visit('/admin/branches')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function branchHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('SCHED-01, D-77: h1, judul halaman, tombol utama, dan kolom tabel cabang', function () {
    branchAdmin();
    $clinic = Clinic::factory()->create();
    $branch = Branch::factory()->for($clinic)->create(['name' => 'Cabang Cempaka', 'address' => 'Jl. Cempaka 12', 'timezone' => 'Asia/Makassar']);

    branchPage()
        ->assertTitleContains('Cabang')
        ->assertScript('document.querySelector("main h1").textContent', 'Cabang')
        ->assertSeeIn('@add-branch-button', 'Tambah cabang')
        ->assertSeeIn('[data-test="branch-table"] thead', 'Nama')
        ->assertSeeIn('[data-test="branch-table"] thead', 'Alamat')
        ->assertSeeIn('[data-test="branch-table"] thead', 'Zona waktu')
        ->assertSeeIn("@branch-{$branch->id}", 'Cabang Cempaka')
        ->assertSeeIn("@branch-{$branch->id}", 'Jl. Cempaka 12')
        ->assertSeeIn("@branch-{$branch->id}", 'Asia/Makassar')
        ->assertSeeIn("[data-test=\"branch-{$branch->id}\"] [data-slot=\"badge\"]", 'Aktif')
        ->assertAttribute("@edit-branch-{$branch->id}", 'aria-label', 'Ubah Cabang Cempaka')
        ->assertDontSee('Belum ada cabang.');
});

it('SCHED-01, D-77: cabang nonaktif ditandai badge Nonaktif dan alamat kosong tampil "—"', function () {
    branchAdmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Lama', 'address' => null, 'is_active' => false]);

    branchPage()
        ->assertSeeIn("[data-test=\"branch-{$branch->id}\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertSeeIn("@branch-{$branch->id}", '—');
});

it('SCHED-01, D-77: daftar kosong menampilkan kalimat state kosong dan tombol utama tetap ada', function () {
    branchAdmin();

    branchPage()
        ->assertSee('Belum ada cabang. Tambah cabang untuk mulai mengatur dokter dan jadwal.')
        ->assertSeeIn('@add-branch-button', 'Tambah cabang');
});

it('SCHED-01, D-77: sheet tambah berisi judul, label field, bawaan Asia/Jakarta, dan tombol Simpan + Kembali', function () {
    branchAdmin();

    branchPage()
        ->click('@add-branch-button')
        ->assertSeeIn('[role="dialog"]', 'Tambah cabang')
        ->assertSeeIn('label[for="name"]', 'Nama cabang')
        ->assertDontSeeIn('label[for="name"]', '(opsional)')
        ->assertSeeIn('label[for="address"]', 'Alamat (opsional)')
        ->assertSeeIn('label[for="timezone"]', 'Zona waktu (opsional)')
        ->assertSeeIn('#timezone', 'WIB — Asia/Jakarta')
        ->assertSeeIn('label[for="is_active"]', 'Cabang aktif')
        ->assertAttribute('#is_active', 'aria-checked', 'true')
        ->assertSeeIn('@save-branch-button', 'Simpan')
        ->assertSeeIn('@cancel-branch-button', 'Kembali')
        ->assertSeeIn('[role="dialog"] button .sr-only', 'Tutup');
});

it('SCHED-01, D-76, D-77: tambah cabang menampilkan toast bernama cabang dan baris baru', function () {
    branchAdmin();
    Clinic::factory()->create();

    $page = branchPage()
        ->click('@add-branch-button')
        ->fill('#name', 'Klinik Cempaka')
        ->fill('#address', 'Jl. Melati 5')
        ->press('@save-branch-button')
        ->assertSee('Cabang Klinik Cempaka berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $branch = Branch::query()->sole();
    expect($branch->name)->toBe('Klinik Cempaka')->and($branch->address)->toBe('Jl. Melati 5')
        ->and($branch->timezone)->toBe('Asia/Jakarta')->and($branch->is_active)->toBeTrue();

    $page->assertSeeIn("@branch-{$branch->id}", 'Klinik Cempaka')
        ->assertSeeIn("@branch-{$branch->id}", 'Jl. Melati 5')
        ->assertSeeIn("@branch-{$branch->id}", 'Asia/Jakarta')
        ->assertDontSee('Belum ada cabang.');
});

it('SCHED-01, D-77: zona waktu dipilih dari tiga zona Indonesia dan tersimpan ke server', function () {
    branchAdmin();
    Clinic::factory()->create();

    branchPage()
        ->click('@add-branch-button')
        ->fill('#name', 'Cabang Timur')
        ->click('#timezone')
        ->assertSee('WITA — Asia/Makassar')
        ->assertSee('WIT — Asia/Jayapura')
        ->click('[role="option"]:has-text("WIT — Asia/Jayapura")')
        ->press('@save-branch-button')
        ->assertSee('Cabang Cabang Timur berhasil ditambahkan.');

    expect(Branch::query()->sole()->timezone)->toBe('Asia/Jayapura');
});

it('SCHED-01, design/04 §2.1: galat tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
    branchAdmin();
    Clinic::factory()->create();

    branchPage()
        ->click('@add-branch-button')
        ->fill('#address', 'Jl. Melati 5')
        ->press('@save-branch-button')
        ->assertSeeIn('#name-error', 'Nama cabang wajib diisi.')
        ->assertAttribute('#name', 'aria-invalid', 'true')
        ->assertAttribute('#name', 'aria-describedby', 'name-error')
        ->assertScript('document.activeElement.id', 'name')
        ->assertPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(Branch::query()->count())->toBe(0);
});

it('OPS-07, D-77: ubah cabang membuka sheet berisi nilai saat ini, menyimpan, lalu menampilkan toast dan baris baru', function () {
    branchAdmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Lama', 'address' => 'Alamat lama', 'timezone' => 'Asia/Makassar']);

    $page = branchPage()
        ->click("@edit-branch-{$branch->id}")
        ->assertSeeIn('[role="dialog"]', 'Ubah cabang Cabang Lama')
        ->assertValue('#name', 'Cabang Lama')
        ->assertValue('#address', 'Alamat lama')
        ->assertSeeIn('#timezone', 'WITA — Asia/Makassar')
        ->assertAttribute('#is_active', 'aria-checked', 'true')
        ->fill('#name', 'Cabang Baru')
        ->fill('#address', 'Alamat baru')
        ->press('@save-branch-button')
        ->assertSee('Cabang Cabang Baru berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $branch->refresh();
    expect($branch->name)->toBe('Cabang Baru')->and($branch->address)->toBe('Alamat baru')
        ->and($branch->timezone)->toBe('Asia/Makassar')->and($branch->is_active)->toBeTrue();

    $page->assertSeeIn("@branch-{$branch->id}", 'Cabang Baru')
        ->assertSeeIn("@branch-{$branch->id}", 'Alamat baru');
});

it('OPS-07, D-77: kotak centang Cabang aktif menonaktifkan dan mengaktifkan kembali cabang tanpa dialog', function () {
    branchAdmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Bergilir']);

    branchPage()
        ->click("@edit-branch-{$branch->id}")
        ->click('#is_active')
        ->assertAttribute('#is_active', 'aria-checked', 'false')
        ->press('@save-branch-button')
        ->assertSee('Cabang Cabang Bergilir berhasil diperbarui.')
        ->assertSeeIn("[data-test=\"branch-{$branch->id}\"] [data-slot=\"badge\"]", 'Nonaktif');
    expect($branch->refresh()->is_active)->toBeFalse();

    visit('/admin/branches')->resize(1440, 900)->refresh()
        ->click("@edit-branch-{$branch->id}")
        ->assertAttribute('#is_active', 'aria-checked', 'false')
        ->click('#is_active')
        ->press('@save-branch-button')
        ->assertSeeIn("[data-test=\"branch-{$branch->id}\"] [data-slot=\"badge\"]", 'Aktif');
    expect($branch->refresh()->is_active)->toBeTrue();
});

it('OPS-07, D-77: zona waktu di luar tiga pilihan tetap tampil sebagai opsi dan tidak berubah saat disimpan', function () {
    branchAdmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Luar', 'timezone' => 'Europe/London']);

    branchPage()
        ->click("@edit-branch-{$branch->id}")
        ->assertSeeIn('#timezone', 'Europe/London')
        ->fill('#name', 'Cabang Luar Negeri')
        ->press('@save-branch-button')
        ->assertSee('Cabang Cabang Luar Negeri berhasil diperbarui.');

    expect($branch->refresh()->timezone)->toBe('Europe/London');
});

it('design/07 §5: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Ubah', function () {
    branchAdmin();
    $branch = Branch::factory()->create();

    $page = branchPage()
        ->click("@edit-branch-{$branch->id}")
        ->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 10; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "edit-branch-{$branch->id}");
});

it('08-testing §5A: keyboard — Enter pada tombol utama membuka sheet, Enter di field mengirim form, fokus kembali ke pemicu', function () {
    branchAdmin();
    Clinic::factory()->create();

    $page = branchPage();
    $page->script('() => document.querySelector(\'[data-test="add-branch-button"]\').focus()');
    $page->keys('@add-branch-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true)
        ->fill('#name', 'Cabang Papan Ketik')
        ->keys('#name', ['Enter'])
        ->assertSee('Cabang Cabang Papan Ketik berhasil ditambahkan.');

    expect(Branch::query()->where('name', 'Cabang Papan Ketik')->exists())->toBeTrue();

    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-branch-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §6, design/04 §1: tanpa scroll horizontal, satu h1, field tetap terlihat, target sentuh sesuai lebar', function () {
    branchAdmin();
    $branch = Branch::factory()->create([
        'name' => 'Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak',
        'address' => 'Jalan Panjang Sekali Nomor 1234567890 Kelurahan Contoh Kecamatan Contoh Kota Contoh Provinsi Contoh',
        'timezone' => 'Asia/Jayapura',
    ]);

    $page = visit('/admin/branches');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Cabang')
            ->assertSeeIn("@branch-{$branch->id}", 'Cabang Dengan Nama Yang Cukup Panjang')
            ->assertSeeIn("@branch-{$branch->id}", 'Jalan Panjang Sekali')
            ->assertSeeIn("@branch-{$branch->id}", 'Asia/Jayapura')
            ->assertSeeIn("@branch-{$branch->id}", 'Aktif');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(branchHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="add-branch-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"edit-branch-{$branch->id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");

        $page->click('@add-branch-button')->assertPresent('[role="dialog"]');
        expect($page->script(branchHorizontalScroll()))->toBeFalse("lebar {$width}");
    }
});

it('NFR-01, design/03 §6: di ponsel tabel menjadi daftar dua baris tanpa header terlihat', function () {
    branchAdmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Ponsel', 'address' => 'Jl. Ponsel 1']);

    $page = branchPage(390);

    expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute')
        ->and($page->script("() => document.querySelector('[data-test=\"branch-{$branch->id}\"]').getBoundingClientRect().height"))
        ->toBeGreaterThanOrEqual(64);
});

it('ACCESS-08, design/03 §2.1, D-77: superadmin melihat grup Administrasi berisi Cabang, aktif di halamannya (urutan lengkap: D-81)', function () {
    branchAdmin();

    branchPage()
        ->assertSeeIn(BRANCH_SIDEBAR, 'Administrasi')
        ->assertSeeIn(BRANCH_NAV, 'Cabang')
        ->assertCount(BRANCH_NAV, 1)
        ->assertAttribute(BRANCH_NAV, 'href', '/admin/branches')
        ->assertAttribute('[data-sidebar="sidebar"] [data-active="true"][data-test^="nav-"]', 'data-test', 'nav-admin-branches')
        ->assertSeeIn(BRANCH_SIDEBAR, 'Audit log')
        // D-262 [lama: Kondisi gigi dan WhatsApp langsung tampil — diubah atas izin D-254 c]: keduanya anak Pengaturan sistem.
        ->assertDontSeeIn(BRANCH_SIDEBAR, 'Kondisi gigi')
        ->click('[data-sidebar="sidebar"] [data-test="nav-admin-settings-toggle"]')
        ->assertSeeIn(BRANCH_SIDEBAR, 'Kondisi gigi')
        ->assertSeeIn(BRANCH_SIDEBAR, 'WhatsApp');
});

it('ACCESS-08: menu Cabang di sidebar membuka halaman cabang', function () {
    branchAdmin();

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click(BRANCH_NAV)
        ->assertPathIs('/admin/branches')
        ->assertNoJavaScriptErrors();
});

it('ACCESS-08, ACCESS-09, D-77: menu Cabang tampil hanya bila izin branches.manage dimiliki', function (string $role, bool $explicitPermission, bool $visible, bool $groupVisible = false) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);

    if ($explicitPermission) {
        $user->givePermissionTo('branches.manage');
    }

    $this->actingAs($user);
    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    if ($visible) {
        $page->assertSeeIn(BRANCH_NAV, 'Cabang');
    } else {
        $page->assertMissing(BRANCH_NAV);
        // D-262 [lama: judul "Administrasi" tampil untuk grup berisi Audit log — diubah atas izin D-254 c]: grup satu item tanpa judul.
        $groupVisible ? $page->assertPresent('[data-test="nav-admin-audit-log"]') : $page->assertDontSeeIn(BRANCH_SIDEBAR, 'Administrasi');
    }
})->with([
    'pasien' => ['patient', false, false],
    // D-250: dokter dan asisten kini memegang audit-log.view, jadi grup Administrasi tampil (berisi Audit log), tetapi tanpa menu Cabang.
    'asisten' => ['assistant', false, false, true],
    'dokter' => ['doctor', false, false, true],
    'admin tanpa izin' => ['admin', false, false],
    // D-244 (3): Admin tanpa cabang ditolak gerbang, izin props kosong → menu tidak tampil walau diberi izin eksplisit.
    'admin berizin eksplisit' => ['admin', true, false],
]);
