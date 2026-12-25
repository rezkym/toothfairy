<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;

require_once __DIR__.'/ExpandableTextHelpers.php';

/**
 * [D-402] Isi halaman (h1, judul, kolom, badge, "—", kalimat kosong), isi sheet (label, zona waktu, kotak centang Cabang aktif)
 * dan menu per peran ada di Vitest (`pages/admin/branches`, `branch-table`, `branch-sheet`, `app-sidebar*`) dan Feature;
 * di sini tinggal alur tambah/ubah/galat, keyboard-fokus, dan tata letak.
 * SCHED-01, OPS-07, ACCESS-08/09; halaman `admin/branches` (domains/02-access-organization/ui.md §2.1, teks D-77), tabel & daftar
 * design/04-components/03-tables-lists.md §Tabel dan bingkai gulir + design/03-layout-navigation.md §6, sheet design/04-components/05-overlays-feedback.md §2, field design/04-components/01-buttons-forms.md §3, menu design/03-layout-navigation-sidebar.md §2.1,
 * kontrak D-76 (domains/02-access-organization/backend.md §1 dan §3).
 */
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

it('SCHED-01, design/04-components/01-buttons-forms.md §5: galat tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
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
        ->click("@branch-{$branch->id}-menu")->click("@edit-branch-{$branch->id}")
        ->assertSeeIn('[role="dialog"]', 'Ubah cabang Cabang Lama')
        ->assertValue('#name', 'Cabang Lama')
        ->assertValue('#address', 'Alamat lama')
        ->assertSeeIn('#timezone', 'WITA — Asia/Makassar')
        ->assertAttribute('#is_active', 'aria-checked', 'true')
        ->assertScript('() => { const box = document.querySelector("#is_active").getBoundingClientRect(); const text = document.createRange(); text.selectNodeContents(document.querySelector(\'label[for="is_active"]\')); const label = text.getBoundingClientRect(); return Math.abs((box.top + box.bottom) / 2 - (label.top + label.bottom) / 2) <= 2; }', true)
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

it('design/06-accessibility.md §Fokus keyboard: sheet mengurung fokus, Esc menutup, dan fokus kembali ke pemicu menu baris', function () {
    branchAdmin();
    $branch = Branch::factory()->create();

    $page = branchPage()
        ->click("@branch-{$branch->id}-menu")->click("@edit-branch-{$branch->id}")
        ->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 10; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "branch-{$branch->id}-menu");
});

it('06-testing-pola-browser.md §Keyboard saja: keyboard — Enter pada tombol utama membuka sheet, Enter di field mengirim form, fokus kembali ke pemicu', function () {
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

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1: tanpa scroll horizontal, satu h1, field tetap terlihat, target sentuh sesuai lebar', function () {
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
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"branch-{$branch->id}-menu\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");

        // Ponsel: tabel menjadi daftar dua baris tanpa header terlihat (design/03-layout-navigation.md §6) — digabung dari test ponsel terpisah [D-402].
        if ($width === 390) {
            expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"branch-{$branch->id}\"]').getBoundingClientRect().height"))
                ->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        $page->click('@add-branch-button')->assertPresent('[role="dialog"]');
        expect($page->script(branchHorizontalScroll()))->toBeFalse("lebar {$width}");
    }
});

const BRANCH_SHEET_NO_SIDE_SCROLL = <<<'JS'
() => {
    const sheet = document.querySelector('[role="dialog"]');
    const field = document.querySelector('[role="dialog"] #contact_phone').getBoundingClientRect();

    return sheet.scrollWidth <= sheet.clientWidth && field.right <= sheet.getBoundingClientRect().right
        && document.documentElement.scrollWidth <= window.innerWidth;
}
JS;

it('PK-44.7, D-611: Superadmin mengisi Nomor kontak cabang saat tambah dan ubah, lalu mengosongkannya', function () {
    branchAdmin();
    Clinic::factory()->create();

    branchPage()
        ->click('@add-branch-button')
        ->fill('#name', 'Klinik Cempaka')
        ->fill('#contact_phone', '0751 300300')
        ->press('@save-branch-button')
        ->assertSee('Cabang Klinik Cempaka berhasil ditambahkan.')
        ->assertNoJavaScriptErrors();
    $branch = Branch::query()->sole();
    expect($branch->contact_phone)->toBe('0751 300300');

    branchPage()->click("@branch-{$branch->id}-menu")->click("@edit-branch-{$branch->id}")
        ->assertValue('#contact_phone', '0751 300300')
        ->fill('#contact_phone', '')
        ->press('@save-branch-button')
        ->assertSee('Cabang Klinik Cempaka berhasil diperbarui.');
    expect($branch->refresh()->contact_phone)->toBeNull();
});

it('PK-44.7, design/04-components/01-buttons-forms.md §5: galat format Nomor kontak cabang tampil di bawah isian di dalam sheet', function () {
    branchAdmin();
    $branch = Branch::factory()->create();

    branchPage()->click("@branch-{$branch->id}-menu")->click("@edit-branch-{$branch->id}")
        ->fill('#contact_phone', 'abc')
        ->press('@save-branch-button')
        ->assertSeeIn('#contact_phone-error', 'Nomor kontak cabang hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka.')
        ->assertAttribute('#contact_phone', 'aria-invalid', 'true')
        ->assertScript('document.activeElement.id', 'contact_phone')
        ->assertNoJavaScriptErrors();
});

it('PK-44.7, 06-testing-pola-browser.md §Sheet dan dialog: isian Nomor kontak cabang di sheet tanpa gulir samping di 390/768/1440', function () {
    branchAdmin();
    $branch = Branch::factory()->create(['name' => str_repeat('Cabang Nama Sangat Panjang ', 2), 'contact_phone' => '+62 751 123456']);
    $page = visit('/admin/branches');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $page->click("@branch-{$branch->id}-menu")->click("@edit-branch-{$branch->id}")->assertPresent('[role="dialog"] #contact_phone');
        $page->assertScript(BRANCH_SHEET_NO_SIDE_SCROLL, true);
        expect($page->script('() => Math.round(document.querySelector("[role=\"dialog\"] #contact_phone").getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});

const BRANCH_EDIT_SHEET_SETTLED = <<<'JS'
() => {
    const sheet = document.querySelector('[role="dialog"][data-state="open"]');
    return sheet !== null && sheet.getAnimations({ subtree: true }).every(animation => animation.playState !== 'running');
}
JS;

it('D-955: menu cabang tetap di tempat dan membuka sheet Ubah di 768/800/1024 saat alamat mendekati batas dua baris', function (string $address) {
    branchAdmin();
    $branch = Branch::factory()->create([
        'name' => str_repeat('Cabang Nama Sangat Panjang ', 2),
        'address' => $address,
        'timezone' => 'Asia/Jakarta',
    ]);
    $page = visit('/admin/branches');

    foreach ([768, 800, 1024] as $width) {
        $page->resize($width, 900)->refresh()->assertPresent("@branch-{$branch->id}-menu");

        expect(expandableTextPositions($page, "[data-test=\"branch-{$branch->id}-menu\"]", 60))->toHaveCount(1, "lebar {$width}: menu cabang bergeser");

        // Syarat batas hanya di 768 px. Di 800 px kata terakhir hanya beberapa piksel dari titik pindah baris, sehingga
        // hasilnya bisa berbeda antar mesin (diduga karena huruf Linux dan Mac berbeda; tidak diukur). Di 1024 px kolom
        // Alamat lebih sempit dan tidak selalu di batas dua baris.
        if ($width === 768) {
            expect(expandableTextLines($page, "[data-test=\"branch-{$branch->id}\"] td:nth-child(2) p.break-words"))->toBe([3, 2], "lebar {$width}: alamat bukan di batas dua baris");
        }

        $page->click("@branch-{$branch->id}-menu")
            ->click("@edit-branch-{$branch->id}")
            ->assertPresent('[role="dialog"][data-state="open"] #contact_phone')
            ->assertScript(BRANCH_EDIT_SHEET_SETTLED)
            ->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]')
            ->assertNoJavaScriptErrors();
    }
})->with([
    'Rajawali' => 'Jln. Rajawali Barat No. 168, Administrasi Jakarta Pusat 97801, Jatim',
    'Setiabudhi' => 'Psr. Raya Setiabudhi No. 815, Administrasi Jakarta Utara 95047, Sulsel',
]);
