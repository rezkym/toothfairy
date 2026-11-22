<?php

use App\Models\SystemSetting;
use App\Models\User;

/**
 * OPS-07, SCHED-07, ACCESS-08/09; halaman `admin/settings` (design/06 §5: baris label kiri + panel field kanan,
 * satu tombol Simpan per seksi [TASTE §8.2]; teks D-109), field & galat design/04 §2.1–§2.2, menu design/03 §2.1,
 * fokus design/07 §5, kontrak D-108 (03-system-design §2.2).
 */
const SETTING_SIDEBAR = '[data-sidebar="sidebar"]';
const SETTING_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-settings"]';
const SETTING_SECTION = '[data-test="settings-section-default-session-capacity"]';
const SETTING_FIELD = '#default_session_capacity';

function settingAdmin(int $capacity = 5): User
{
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    SystemSetting::factory()->create(['value' => $capacity]);
    test()->actingAs($admin);

    return $admin;
}

function settingPage(int $width = 1440): mixed
{
    return visit('/admin/settings')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function settingHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

function settingBox(string $selector, string $property): string
{
    return "() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().{$property})";
}

it('OPS-07, D-109: judul, h1, seksi kuota default (label + deskripsi kiri, field kanan) dan tombol Simpan', function () {
    settingAdmin(5);

    settingPage()
        ->assertTitleContains('Pengaturan sistem')
        ->assertScript('document.querySelector("main h1").textContent', 'Pengaturan sistem')
        ->assertSeeIn(SETTING_SECTION, 'Kuota default sesi')
        ->assertSeeIn(SETTING_SECTION, 'Jumlah pasien yang dapat mendaftar pada satu sesi. Dipakai sebagai isian awal saat membuat jadwal atau sesi baru. Jadwal dan sesi yang sudah ada tidak berubah.')
        ->assertSeeIn('label[for="default_session_capacity"]', 'Kuota default')
        ->assertValue(SETTING_FIELD, '5')
        ->assertSeeIn(SETTING_SECTION, 'Isi bilangan bulat 1–65535.')
        ->assertSeeIn('@save-default-session-capacity-button', 'Simpan')
        ->assertCount('main button[type="submit"]', 1)
        ->assertAttribute(SETTING_FIELD, 'inputmode', 'numeric');
});

it('design/06 §5, design/04 §3: ≥768px label di kiri dan panel field di kanan, ponsel bertumpuk', function (int $width, bool $sideBySide) {
    settingAdmin();

    $page = settingPage($width);
    $left = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-label\"]').getBoundingClientRect().right)");
    $panelLeft = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-panel\"]').getBoundingClientRect().left)");
    $labelBottom = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-label\"]').getBoundingClientRect().bottom)");
    $panelTop = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-panel\"]').getBoundingClientRect().top)");

    if ($sideBySide) {
        expect($panelLeft)->toBeGreaterThanOrEqual($left);
    } else {
        expect($panelTop)->toBeGreaterThanOrEqual($labelBottom);
    }
})->with([[390, false], [768, true], [1440, true]]);

it('OPS-07, SCHED-07, D-108: simpan menampilkan toast sukses, nilai baru tampil, dan tersimpan di server', function () {
    $admin = settingAdmin(5);

    settingPage()
        ->fill(SETTING_FIELD, '12')
        ->press('@save-default-session-capacity-button')
        ->assertSee('Pengaturan berhasil disimpan.')
        ->assertValue(SETTING_FIELD, '12')
        ->assertNoJavaScriptErrors();

    $setting = SystemSetting::query()->sole();
    expect($setting->value)->toBe(12)->and($setting->updated_by_user_id)->toBe($admin->id);

    settingPage()->assertValue(SETTING_FIELD, '12');
});

it('design/04 §2.1, D-108: galat di bawah field dengan aria-invalid, aria-describedby, dan fokus ke field', function (string $value, string $message) {
    settingAdmin(5);

    settingPage()
        ->fill(SETTING_FIELD, $value)
        ->press('@save-default-session-capacity-button')
        ->assertSeeIn('#default_session_capacity-error', $message)
        ->assertAttribute(SETTING_FIELD, 'aria-invalid', 'true')
        ->assertAttribute(SETTING_FIELD, 'aria-describedby', 'default_session_capacity-error')
        ->assertScript('document.activeElement.id', 'default_session_capacity')
        ->assertDontSee('Pengaturan berhasil disimpan.')
        ->assertNoJavaScriptErrors();

    expect(SystemSetting::query()->sole()->value)->toBe(5);
})->with([
    'kosong' => ['', 'Isi kuota default.'],
    'nol' => ['0', 'Kuota default minimal 1.'],
    'terlalu besar' => ['65536', 'Kuota default maksimal 65535.'],
    'pecahan' => ['2.5', 'Kuota default harus berupa bilangan bulat.'],
]);

it('design/04 §2.1: galat hilang dan toast tampil setelah nilai diperbaiki', function () {
    settingAdmin(5);

    settingPage()
        ->fill(SETTING_FIELD, '0')
        ->press('@save-default-session-capacity-button')
        ->assertSeeIn('#default_session_capacity-error', 'Kuota default minimal 1.')
        ->fill(SETTING_FIELD, '8')
        ->press('@save-default-session-capacity-button')
        ->assertSee('Pengaturan berhasil disimpan.')
        ->assertMissing('#default_session_capacity-error')
        ->assertMissing('#key-error');

    expect(SystemSetting::query()->sole()->value)->toBe(8);
});

it('08-testing §5A, design/07 §5: keyboard — Tab dari field ke Simpan, Enter di field mengirim form, fokus terlihat', function () {
    settingAdmin(5);

    $page = settingPage();
    $page->script('() => document.querySelector("#default_session_capacity").focus()');
    $page->assertScript('document.activeElement.id', 'default_session_capacity');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys(SETTING_FIELD, ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'save-default-session-capacity-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->fill(SETTING_FIELD, '9')
        ->keys(SETTING_FIELD, ['Enter'])
        ->assertSee('Pengaturan berhasil disimpan.');

    expect(SystemSetting::query()->sole()->value)->toBe(9);
});

it('NFR-01, design/04 §1, design/03 §6: tanpa scroll horizontal, satu h1, target sentuh sesuai lebar', function () {
    settingAdmin(5);

    $page = visit('/admin/settings');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Pengaturan sistem')
            ->assertSeeIn(SETTING_SECTION, 'Kuota default sesi')
            ->assertSeeIn('@save-default-session-capacity-button', 'Simpan');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(settingHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script(settingBox(SETTING_FIELD, 'height')))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script(settingBox('[data-test="save-default-session-capacity-button"]', 'height')))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        $page->fill(SETTING_FIELD, '0')->press('@save-default-session-capacity-button')
            ->assertSeeIn('#default_session_capacity-error', 'Kuota default minimal 1.');
        expect($page->script(settingHorizontalScroll()))->toBeFalse("lebar {$width}");
    }
});

it('ACCESS-08, design/03 §2.1, D-109: superadmin melihat menu Pengaturan sistem di grup Administrasi, aktif di halamannya', function () {
    settingAdmin();

    settingPage()
        ->assertSeeIn(SETTING_SIDEBAR, 'Administrasi')
        ->assertSeeIn(SETTING_NAV, 'Pengaturan sistem')
        ->assertCount(SETTING_NAV, 1)
        ->assertAttribute(SETTING_NAV, 'href', '/admin/settings')
        ->assertAttribute('[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-admin-settings');

    // D-262 [lama: urutan datar ..., nav-admin-audit-log, nav-admin-whatsapp — diubah atas izin D-254 c]: Dokter anak Cabang;
    // Kondisi gigi, Teks persetujuan, WhatsApp anak Pengaturan sistem; Audit log item tingkat atas terakhir. Induk yang tertutup dibuka dulu.
    $adminPage = visit('/admin/settings')->resize(1440, 900)->refresh();
    $adminPage->script('() => document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test$="-toggle"][aria-expanded="false"]\').forEach((button) => button.click())');
    $order = $adminPage->script('() => [...document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test^="nav-admin-"]\')].map((el) => el.dataset.test).filter((id) => !id.endsWith("-toggle"))');
    expect($order)->toBe(['nav-admin-users', 'nav-admin-branches', 'nav-admin-doctors', 'nav-admin-settings', 'nav-admin-tooth-conditions', 'nav-admin-consent-texts', 'nav-admin-whatsapp', 'nav-admin-audit-log']);
});

it('ACCESS-08: menu Pengaturan sistem di sidebar membuka halaman pengaturan', function () {
    settingAdmin();

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click(SETTING_NAV)
        ->assertPathIs('/admin/settings')
        ->assertSeeIn(SETTING_SECTION, 'Kuota default sesi')
        ->assertNoJavaScriptErrors();
});

it('ACCESS-08, ACCESS-09, D-108: role lain tidak melihat menu maupun halaman; admin berizin eksplisit melihatnya', function (string $role, bool $explicitPermission, bool $visible) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    SystemSetting::factory()->create(['value' => 5]);

    if ($explicitPermission) {
        $user->givePermissionTo('settings.manage');
    }

    $this->actingAs($user);
    $menu = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    if ($visible) {
        $menu->assertSeeIn(SETTING_NAV, 'Pengaturan sistem');
    } else {
        $menu->assertMissing(SETTING_NAV)->assertDontSeeIn(SETTING_SIDEBAR, 'Pengaturan sistem');
    }

    $page = visit('/admin/settings')->resize(1440, 900)->refresh();

    if ($visible) {
        $page->assertPresent(SETTING_SECTION);
    } else {
        $page->assertMissing(SETTING_SECTION)->assertDontSee('Kuota default sesi');
    }
})->with([
    'pasien' => ['patient', false, false],
    'asisten' => ['assistant', false, false],
    'dokter' => ['doctor', false, false],
    'admin tanpa izin' => ['admin', false, false],
    // D-244 (3): Admin tanpa cabang ditolak gerbang, izin props kosong → menu tidak tampil walau diberi izin eksplisit.
    'admin berizin eksplisit' => ['admin', true, false],
]);
