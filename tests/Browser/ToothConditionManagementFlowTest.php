<?php

use App\Models\ToothCondition;
use App\Models\User;

/**
 * ODONTO-02, D-12, D-215; halaman `admin/tooth-conditions` (design/06 §5), tabel & daftar design/04 §7.1 + design/03 §6,
 * sheet design/04 §8.2, field design/04 §2.1, kosong design/04 §10, fokus D-114, menu design/03 §2.1.
 * Hanya yang tak bisa dibuktikan Feature/Vitest (08 §3 D-111): alur ujung-ke-ujung, ukuran/warna terhitung, keyboard.
 */
const TOOTH_CONDITION_SIDEBAR = '[data-sidebar="sidebar"]';
const TOOTH_CONDITION_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-tooth-conditions"]';
const TOOTH_CONDITION_AMBER = 'rgb(217, 119, 6)';

function toothConditionAdmin(): User
{
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    test()->actingAs($admin);

    return $admin;
}

function toothConditionPage(int $width = 1440): mixed
{
    return visit('/admin/tooth-conditions')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function toothConditionHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('ODONTO-02, D-215: h1, judul halaman, tombol utama, kolom, dan isi baris tabel kondisi gigi', function () {
    toothConditionAdmin();
    $filled = ToothCondition::factory()->create([
        'code' => 'caries', 'label' => 'Karies (berlubang)', 'symbol' => 'KRS', 'color' => '#D97706', 'sort_order' => 0,
    ]);
    $blank = ToothCondition::factory()->create(['code' => 'filling', 'label' => 'Tambalan', 'sort_order' => 1, 'is_active' => false]);

    toothConditionPage()
        ->assertTitleContains('Kondisi gigi')
        ->assertScript('document.querySelector("main h1").textContent', 'Kondisi gigi')
        ->assertSeeIn('@add-tooth-condition-button', 'Tambah kondisi')
        ->assertSeeIn('[data-test="tooth-condition-table"] thead', 'Kode')
        ->assertSeeIn('[data-test="tooth-condition-table"] thead', 'Label')
        ->assertSeeIn('[data-test="tooth-condition-table"] thead', 'Simbol')
        ->assertSeeIn('[data-test="tooth-condition-table"] thead', 'Warna')
        ->assertSeeIn('[data-test="tooth-condition-table"] thead', 'Status')
        ->assertSeeIn("@tooth-condition-{$filled->id}", 'caries')
        ->assertSeeIn("@tooth-condition-{$filled->id}", 'Karies (berlubang)')
        ->assertSeeIn("@tooth-condition-{$filled->id}", 'KRS')
        ->assertSeeIn("@tooth-condition-{$filled->id}", '#D97706')
        ->assertSeeIn("[data-test=\"tooth-condition-{$filled->id}\"] [data-slot=\"badge\"]", 'Aktif')
        ->assertAttribute("@edit-tooth-condition-{$filled->id}", 'aria-label', 'Ubah Karies (berlubang)')
        ->assertScript("getComputedStyle(document.querySelector('[data-test=\"tooth-condition-{$filled->id}\"] [data-test=\"tooth-condition-swatch\"]')).backgroundColor", TOOTH_CONDITION_AMBER)
        ->assertScript("document.querySelectorAll('[data-test=\"tooth-condition-{$blank->id}\"] [data-test=\"tooth-condition-swatch\"]').length", 0)
        ->assertScript("(document.querySelector('[data-test=\"tooth-condition-{$blank->id}\"]').textContent.match(/Belum diatur/g) || []).length", 2)
        ->assertSeeIn("[data-test=\"tooth-condition-{$blank->id}\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertDontSee('Belum ada kondisi gigi.');
});

it('ODONTO-02, design/04 §10: daftar kosong menampilkan kalimat state kosong dan tombol utama tetap ada', function () {
    toothConditionAdmin();

    toothConditionPage()
        ->assertSee('Belum ada kondisi gigi. Tambah kondisi agar dokter bisa mengisi odontogram.')
        ->assertSeeIn('@add-tooth-condition-button', 'Tambah kondisi');
});

it('ODONTO-02, D-215: sheet tambah berisi judul, label, bantuan, status aktif bawaan, Simpan + Kembali, tanpa peringatan surut', function () {
    toothConditionAdmin();

    toothConditionPage()
        ->click('@add-tooth-condition-button')
        ->assertSeeIn('[role="dialog"]', 'Tambah kondisi')
        ->assertSeeIn('label[for="label"]', 'Label')
        ->assertDontSeeIn('label[for="label"]', '(opsional)')
        ->assertSeeIn('label[for="symbol"]', 'Simbol (opsional)')
        ->assertSeeIn('[role="dialog"]', 'Singkatan di grafik odontogram. Disarankan 3 huruf, maksimal 4.')
        ->assertAttribute('#symbol', 'maxlength', '4')
        ->assertSeeIn('label[for="color"]', 'Warna (opsional)')
        ->assertSeeIn('[role="dialog"]', 'Contoh: #D97706. Kosongkan bila belum diatur.')
        ->assertSeeIn('label[for="is_active"]', 'Kondisi aktif')
        ->assertSeeIn('[role="dialog"]', 'Kondisi nonaktif tidak bisa dipilih untuk catatan baru. Catatan lama tetap tampil.')
        ->assertAttribute('#is_active', 'aria-checked', 'true')
        ->assertSeeIn('@save-tooth-condition-button', 'Simpan')
        ->assertSeeIn('@cancel-tooth-condition-button', 'Kembali')
        ->assertSeeIn('[role="dialog"] button .sr-only', 'Tutup')
        ->assertDontSee('Perubahan label dan simbol juga tampil pada catatan odontogram lama.');
});

it('ODONTO-02, D-215: pratinjau warna di sheet mengikuti isian dan hilang bila nilai tidak sah', function () {
    toothConditionAdmin();

    toothConditionPage()
        ->click('@add-tooth-condition-button')
        ->assertScript('document.querySelectorAll(\'[role="dialog"] [data-test="tooth-condition-swatch"]\').length', 0)
        ->fill('#color', '#d97706')
        ->assertScript('getComputedStyle(document.querySelector(\'[role="dialog"] [data-test="tooth-condition-swatch"]\')).backgroundColor', TOOTH_CONDITION_AMBER)
        ->fill('#color', 'merah')
        ->assertScript('document.querySelectorAll(\'[role="dialog"] [data-test="tooth-condition-swatch"]\').length', 0);
});

it('ODONTO-02, D-12, D-215: tambah kondisi menampilkan toast bernama kondisi, baris baru, dan code otomatis', function () {
    toothConditionAdmin();

    $page = toothConditionPage()
        ->click('@add-tooth-condition-button')
        ->fill('#label', 'Karies Sekunder')
        ->fill('#symbol', 'KSK')
        ->fill('#color', '#0f766e')
        ->press('@save-tooth-condition-button')
        ->assertSee('Kondisi Karies Sekunder berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $condition = ToothCondition::query()->sole();
    expect($condition->code)->toBe('karies_sekunder')->and($condition->label)->toBe('Karies Sekunder')
        ->and($condition->symbol)->toBe('KSK')->and($condition->color)->toBe('#0F766E')->and($condition->is_active)->toBeTrue();

    $page->assertSeeIn("@tooth-condition-{$condition->id}", 'karies_sekunder')
        ->assertSeeIn("@tooth-condition-{$condition->id}", 'Karies Sekunder')
        ->assertSeeIn("@tooth-condition-{$condition->id}", '#0F766E')
        ->assertDontSee('Belum ada kondisi gigi.');
});

it('ODONTO-02, design/04 §2.1: galat di bawah field dengan aria-describedby dan fokus ke field galat pertama', function () {
    toothConditionAdmin();
    ToothCondition::factory()->create(['label' => 'Tambalan']);

    toothConditionPage()
        ->click('@add-tooth-condition-button')
        ->fill('#symbol', 'KSK')
        ->press('@save-tooth-condition-button')
        ->assertSeeIn('#label-error', 'Label wajib diisi.')
        ->assertAttribute('#label', 'aria-invalid', 'true')
        ->assertAttribute('#label', 'aria-describedby', 'label-error')
        ->assertScript('document.activeElement.id', 'label')
        ->fill('#label', 'tambalan')
        ->fill('#color', 'merah')
        ->press('@save-tooth-condition-button')
        ->assertSeeIn('#label-error', 'Label sudah dipakai kondisi lain.')
        ->assertSeeIn('#color-error', 'Warna harus berformat #RRGGBB, contoh #D97706.')
        ->assertAttribute('#color', 'aria-describedby', 'color-error')
        ->assertScript('document.activeElement.id', 'label')
        ->assertPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(ToothCondition::query()->count())->toBe(1);
});

it('ODONTO-02, D-12, D-215: ubah kondisi membuka sheet berisi nilai saat ini dan peringatan surut, menyimpan, toast, code tetap', function () {
    toothConditionAdmin();
    $condition = ToothCondition::factory()->create([
        'code' => 'caries', 'label' => 'Karies (berlubang)', 'symbol' => 'KRS', 'color' => '#D97706',
    ]);

    $page = toothConditionPage()
        ->click("@edit-tooth-condition-{$condition->id}")
        ->assertSeeIn('[role="dialog"]', 'Ubah kondisi Karies (berlubang)')
        ->assertSeeIn('[role="dialog"]', 'Perubahan label dan simbol juga tampil pada catatan odontogram lama.')
        ->assertValue('#label', 'Karies (berlubang)')
        ->assertValue('#symbol', 'KRS')
        ->assertValue('#color', '#D97706')
        ->assertAttribute('#is_active', 'aria-checked', 'true')
        ->fill('#label', 'Karies Gigi')
        ->fill('#symbol', '')
        ->fill('#color', '')
        ->press('@save-tooth-condition-button')
        ->assertSee('Kondisi Karies Gigi berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $condition->refresh();
    expect($condition->code)->toBe('caries')->and($condition->label)->toBe('Karies Gigi')
        ->and($condition->symbol)->toBeNull()->and($condition->color)->toBeNull();

    $page->assertSeeIn("@tooth-condition-{$condition->id}", 'Karies Gigi')
        ->assertSeeIn("@tooth-condition-{$condition->id}", 'caries')
        // Dua sel kosong (simbol dan warna) → dua teks; `assertSeeIn` menolak teks ganda (strict mode Playwright).
        ->assertScript("(document.querySelector('[data-test=\"tooth-condition-{$condition->id}\"]').textContent.match(/Belum diatur/g) || []).length", 2);
});

it('ODONTO-02, D-215: kotak centang Kondisi aktif menonaktifkan dan mengaktifkan kembali kondisi tanpa dialog', function () {
    toothConditionAdmin();
    $condition = ToothCondition::factory()->create(['label' => 'Bergilir']);

    toothConditionPage()
        ->click("@edit-tooth-condition-{$condition->id}")
        ->click('#is_active')
        ->assertAttribute('#is_active', 'aria-checked', 'false')
        ->press('@save-tooth-condition-button')
        ->assertSee('Kondisi Bergilir berhasil diperbarui.')
        ->assertSeeIn("[data-test=\"tooth-condition-{$condition->id}\"] [data-slot=\"badge\"]", 'Nonaktif');
    expect($condition->refresh()->is_active)->toBeFalse();

    toothConditionPage()
        ->click("@edit-tooth-condition-{$condition->id}")
        ->assertAttribute('#is_active', 'aria-checked', 'false')
        ->click('#is_active')
        ->press('@save-tooth-condition-button')
        ->assertSeeIn("[data-test=\"tooth-condition-{$condition->id}\"] [data-slot=\"badge\"]", 'Aktif');
    expect($condition->refresh()->is_active)->toBeTrue();
});

it('design/07 §5: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Ubah', function () {
    toothConditionAdmin();
    $condition = ToothCondition::factory()->create();

    $page = toothConditionPage()
        ->click("@edit-tooth-condition-{$condition->id}")
        ->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 10; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "edit-tooth-condition-{$condition->id}");
});

it('08-testing §5A, D-114: keyboard — Enter membuka sheet, Enter di field mengirim form, fokus kembali ke pemicu dengan cincin fokus', function () {
    toothConditionAdmin();

    $page = toothConditionPage();
    $page->script('() => document.querySelector(\'[data-test="add-tooth-condition-button"]\').focus()');
    $page->keys('@add-tooth-condition-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true)
        ->fill('#label', 'Papan Ketik')
        ->keys('#label', ['Enter'])
        ->assertSee('Kondisi Papan Ketik berhasil ditambahkan.');

    expect(ToothCondition::query()->where('label', 'Papan Ketik')->exists())->toBeTrue();

    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-tooth-condition-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §6, design/04 §1: tanpa scroll horizontal, satu h1, kotak warna 16px, target sentuh, daftar dua baris di ponsel', function () {
    toothConditionAdmin();
    $condition = ToothCondition::factory()->create([
        'code' => str_repeat('kode', 10),
        'label' => 'Kondisi Dengan Label Yang Cukup Panjang Sekali Untuk Menguji Tata Letak Halaman',
        'symbol' => 'ABCD', 'color' => '#D97706',
    ]);

    $page = visit('/admin/tooth-conditions');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Kondisi gigi')
            ->assertSeeIn("@tooth-condition-{$condition->id}", 'Kondisi Dengan Label Yang Cukup Panjang')
            ->assertSeeIn("@tooth-condition-{$condition->id}", 'ABCD')
            ->assertSeeIn("@tooth-condition-{$condition->id}", '#D97706')
            ->assertSeeIn("@tooth-condition-{$condition->id}", 'Aktif');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(toothConditionHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="tooth-condition-swatch"]\').getBoundingClientRect().width)'))->toBe(16, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="add-tooth-condition-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"edit-tooth-condition-{$condition->id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");

        if ($width < 768) {
            expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"tooth-condition-{$condition->id}\"]').getBoundingClientRect().height"))
                ->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        $page->click("@edit-tooth-condition-{$condition->id}")->assertPresent('[role="dialog"]');
        expect($page->script(toothConditionHorizontalScroll()))->toBeFalse("lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});

it('ODONTO-02, design/03 §2.1, D-215: grup Administrasi memuat Kondisi gigi sesudah Pengaturan sistem dan sebelum WhatsApp, aktif di halamannya', function () {
    toothConditionAdmin();

    toothConditionPage()
        ->assertSeeIn(TOOTH_CONDITION_SIDEBAR, 'Administrasi')
        ->assertSeeIn(TOOTH_CONDITION_NAV, 'Kondisi gigi')
        ->assertCount(TOOTH_CONDITION_NAV, 1)
        ->assertAttribute(TOOTH_CONDITION_NAV, 'href', '/admin/tooth-conditions')
        ->assertAttribute('[data-sidebar="sidebar"] [data-active="true"][data-test^="nav-"]', 'data-test', 'nav-admin-tooth-conditions')
        ->assertSeeIn(TOOTH_CONDITION_SIDEBAR, 'Audit log');
});

it('ODONTO-02: menu Kondisi gigi di sidebar membuka halaman kondisi gigi', function () {
    toothConditionAdmin();

    visit('/dashboard')->resize(1440, 900)->refresh()
        // D-262: anak muncul setelah induknya dibuka (lama: langsung diklik).
        ->click('[data-sidebar="sidebar"] [data-test="nav-admin-settings-toggle"]')
        ->click(TOOTH_CONDITION_NAV)
        ->assertPathIs('/admin/tooth-conditions')
        ->assertNoJavaScriptErrors();
});

it('ACCESS-09, D-215: menu Kondisi gigi tampil hanya bila izin settings.manage dimiliki', function (string $role, bool $explicitPermission, bool $visible) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);

    if ($explicitPermission) {
        $user->givePermissionTo('settings.manage');
    }

    $this->actingAs($user);
    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    if ($visible) {
        $page->assertSeeIn(TOOTH_CONDITION_NAV, 'Kondisi gigi')->assertSeeIn(TOOTH_CONDITION_SIDEBAR, 'Administrasi');
    } else {
        $page->assertMissing(TOOTH_CONDITION_NAV);
    }
})->with([
    'pasien' => ['patient', false, false],
    'dokter' => ['doctor', false, false],
    'admin tanpa izin' => ['admin', false, false],
    // D-244 (3): Admin tanpa cabang ditolak gerbang, izin props kosong → menu tidak tampil walau diberi izin eksplisit.
    'admin berizin eksplisit' => ['admin', true, false],
]);
