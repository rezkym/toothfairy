<?php

use App\Models\SystemSetting;
use App\Models\User;

/**
 * OPS-07, SCHED-07, ACCESS-08/09; halaman `admin/settings` (domains/11-admin-settings/ui.md §2: baris label kiri + panel field kanan,
 * satu tombol Simpan per seksi [TASTE §8.2]; teks D-109), field & galat design/04-components/01-buttons-forms.md §3, §5, §11, menu design/03-layout-navigation-sidebar.md §2.1,
 * fokus design/06-accessibility.md §Fokus keyboard, kontrak D-108 (domains/11-admin-settings/backend.md §1, §2, §5). [D-402] Teks halaman, pesan galat per jenis, dan menu dipindah ke
 * Vitest (`pages/admin/settings`, `app-sidebar*`) dan Feature `SystemSettingManagementTest`; menu per peran ada di test menu gabungan.
 */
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

it('domains/11-admin-settings/ui.md §2, design/04-components/02-cards-alerts-badges.md §1: ≥768px label di kiri dan panel field di kanan, ponsel bertumpuk (390/768/1440)', function () {
    settingAdmin();

    $page = visit('/admin/settings');

    foreach ([[390, false], [768, true], [1440, true]] as [$width, $sideBySide]) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $left = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-label\"]').getBoundingClientRect().right)");
        $panelLeft = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-panel\"]').getBoundingClientRect().left)");
        $labelBottom = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-label\"]').getBoundingClientRect().bottom)");
        $panelTop = $page->script("() => Math.round(document.querySelector('[data-test=\"settings-section-panel\"]').getBoundingClientRect().top)");

        if ($sideBySide) {
            expect($panelLeft)->toBeGreaterThanOrEqual($left, "lebar {$width}");
        } else {
            expect($panelTop)->toBeGreaterThanOrEqual($labelBottom, "lebar {$width}");
        }
    }
});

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

it('design/04-components/01-buttons-forms.md §5, D-108: galat di bawah field dengan aria-invalid, aria-describedby, dan fokus ke field', function () {
    settingAdmin(5);

    settingPage()
        ->fill(SETTING_FIELD, '0')
        ->press('@save-default-session-capacity-button')
        ->assertSeeIn('#default_session_capacity-error', 'Kuota default minimal 1.')
        ->assertAttribute(SETTING_FIELD, 'aria-invalid', 'true')
        ->assertAttribute(SETTING_FIELD, 'aria-describedby', 'default_session_capacity-error')
        ->assertScript('document.activeElement.id', 'default_session_capacity')
        ->assertDontSee('Pengaturan berhasil disimpan.')
        ->assertNoJavaScriptErrors();

    expect(SystemSetting::query()->sole()->value)->toBe(5);
});

it('domains/11-admin-settings/tests.md §2, design/06-accessibility.md §Fokus keyboard: keyboard — Tab dari field ke Simpan, Enter di field mengirim form, fokus terlihat', function () {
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

it('NFR-01, design/04-components/01-buttons-forms.md §1, design/03-layout-navigation.md §6: tanpa scroll horizontal, satu h1, target sentuh sesuai lebar', function () {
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

it('ACCESS-08: menu Pengaturan sistem di sidebar membuka halaman pengaturan', function () {
    settingAdmin();

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click(SETTING_NAV)
        ->assertPathIs('/admin/settings')
        ->assertSeeIn(SETTING_SECTION, 'Kuota default sesi')
        ->assertNoJavaScriptErrors();
});
