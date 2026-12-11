<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\TemporaryPassword;

/**
 * SCHED-02, ACCESS-08/09; halaman `admin/doctors` (domains/02-access-organization/ui.md §2.2, teks D-79), tabel & daftar
 * design/04-components/03-tables-lists.md §Tabel dan bingkai gulir + design/03-layout-navigation.md §6, sheet design/04-components/05-overlays-feedback.md §2, field design/04-components/01-buttons-forms.md §3, menu design/03-layout-navigation-sidebar.md §2.1,
 * kontrak D-78 (domains/02-access-organization/backend.md §1 dan §3). [D-402] Isi tabel, teks sheet "Tambah dokter" dan pesan tanpa cabang dipindah ke Vitest
 * (`pages/admin/doctors`, `doctor-table`, `doctor-sheet`) dan Feature `DoctorManagementTest`; menu Dokter ada di `app-sidebar*`
 * dan test menu gabungan.
 */
function doctorAdmin(): User
{
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    test()->actingAs($admin);

    return $admin;
}

function doctorPage(int $width = 1440): mixed
{
    return visit('/admin/doctors')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function doctorHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('SCHED-02, D-78, D-79: tambah dokter menampilkan toast, baris baru dengan chip cabang, tanpa password sementara', function () {
    doctorAdmin();
    $first = Branch::factory()->create(['name' => 'Cabang Cempaka']);
    $second = Branch::factory()->create(['name' => 'Cabang Melati']);

    $page = doctorPage()
        ->click('@add-doctor-button')
        ->fill('#name', 'Heidi Mariska')
        ->fill('#phone', '0812 3456 7890')
        ->fill('#display_name', 'drg. Heidi Mariska')
        ->fill('#speciality', 'Ortodonti')
        ->click("@branch-option-{$first->id}")
        ->click("@branch-option-{$second->id}")
        ->assertAttribute("@branch-option-{$first->id}", 'aria-checked', 'true')
        ->press('@save-doctor-button')
        ->assertSee('Dokter drg. Heidi Mariska berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $doctor = Doctor::query()->sole();
    $user = $doctor->user()->firstOrFail();
    expect($user->name)->toBe('Heidi Mariska')->and($user->phone)->toBe('6281234567890')
        ->and($doctor->display_name)->toBe('drg. Heidi Mariska')->and($doctor->speciality)->toBe('Ortodonti')
        ->and($doctor->branches()->count())->toBe(2);

    $page->assertSeeIn("@doctor-{$doctor->id}", 'drg. Heidi Mariska')
        ->assertSeeIn("@doctor-{$doctor->id}-account", 'Heidi Mariska')
        ->assertSeeIn("@doctor-{$doctor->id}-branches", 'Cabang Cempaka')
        ->assertSeeIn("@doctor-{$doctor->id}-branches", 'Cabang Melati')
        ->assertSeeIn("@doctor-{$doctor->id}", 'Belum diatur')
        ->assertDontSee('Belum ada dokter.')
        ->assertDontSee(TemporaryPassword::VALUE);
    expect($page->script('() => document.documentElement.outerHTML.includes('.json_encode(TemporaryPassword::VALUE).')'))->toBeFalse();
});

it('SCHED-02, design/04-components/01-buttons-forms.md §5: galat tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
    doctorAdmin();
    Branch::factory()->create();

    doctorPage()
        ->click('@add-doctor-button')
        ->press('@save-doctor-button')
        ->assertSeeIn('#name-error', 'Nama lengkap wajib diisi.')
        ->assertSeeIn('#phone-error', 'Nomor HP wajib diisi.')
        ->assertSeeIn('#display_name-error', 'wajib diisi')
        ->assertSeeIn('#branch_ids-error', 'Cabang wajib diisi.')
        ->assertAttribute('#name', 'aria-invalid', 'true')
        ->assertAttribute('#name', 'aria-describedby', 'name-error')
        ->assertScript('document.getElementById("phone").getAttribute("aria-describedby").split(" ").includes("phone-error")', true)
        ->assertScript('document.getElementById("phone").getAttribute("aria-describedby").split(" ").includes("phone-help")', true)
        ->assertScript('document.getElementById("display_name").getAttribute("aria-describedby").split(" ").includes("display_name-error")', true)
        ->assertScript('document.activeElement.id', 'name')
        ->assertPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(Doctor::query()->count())->toBe(0);
});

it('SCHED-02, design/04-components/01-buttons-forms.md §5: galat cabang saja memindahkan fokus ke kotak centang cabang pertama', function () {
    doctorAdmin();
    $branch = Branch::factory()->create();

    doctorPage()
        ->click('@add-doctor-button')
        ->fill('#name', 'Heidi Mariska')
        ->fill('#phone', '0812 3456 7890')
        ->fill('#display_name', 'drg. Heidi Mariska')
        ->press('@save-doctor-button')
        ->assertSeeIn('#branch_ids-error', 'Cabang wajib diisi.')
        ->assertScript('document.activeElement.dataset.test', "branch-option-{$branch->id}")
        ->assertAttribute("@branch-option-{$branch->id}", 'aria-describedby', 'branch_ids-error')
        ->assertPresent('[role="dialog"]');
});

it('SCHED-02, D-49: nomor HP yang sudah dipakai ditolak dengan pesan di bawah field Nomor HP', function () {
    doctorAdmin();
    $branch = Branch::factory()->create();
    User::factory()->create(['phone' => '6281234567890']);

    doctorPage()
        ->click('@add-doctor-button')
        ->fill('#name', 'Heidi Mariska')
        ->fill('#phone', '0812 3456 7890')
        ->fill('#display_name', 'drg. Heidi Mariska')
        ->click("@branch-option-{$branch->id}")
        ->press('@save-doctor-button')
        ->assertSeeIn('#phone-error', 'Nomor HP sudah dipakai.')
        ->assertScript('document.activeElement.id', 'phone');

    expect(Doctor::query()->count())->toBe(0);
});

it('design/06-accessibility.md §Fokus keyboard: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Tambah dokter', function () {
    doctorAdmin();
    Branch::factory()->create();

    $page = doctorPage();
    $page->script('() => document.querySelector(\'[data-test="add-doctor-button"]\').focus()');
    $page->keys('@add-doctor-button', ['Enter'])->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 12; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-doctor-button');
});

it('06-testing-pola-browser.md §Keyboard saja: keyboard — Spasi memilih cabang, Enter di field mengirim form, fokus kembali ke pemicu', function () {
    doctorAdmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Papan Ketik']);

    $page = doctorPage();
    $page->click('@add-doctor-button')
        ->fill('#name', 'Rani Papan')
        ->fill('#phone', '0812 3456 7890')
        ->fill('#display_name', 'drg. Rani Papan');
    $page->script("() => document.querySelector('[data-test=\"branch-option-{$branch->id}\"]').focus()");
    $page->keys("@branch-option-{$branch->id}", ['Space'])
        ->assertAttribute("@branch-option-{$branch->id}", 'aria-checked', 'true')
        ->keys('#display_name', ['Enter'])
        ->assertSee('Dokter drg. Rani Papan berhasil ditambahkan.');

    expect(Doctor::query()->where('display_name', 'drg. Rani Papan')->exists())->toBeTrue();

    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-doctor-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1: tanpa scroll horizontal, satu h1, field tetap terlihat, target sentuh sesuai lebar', function () {
    doctorAdmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak']);
    $doctor = Doctor::factory()->create([
        'display_name' => 'drg. Nama Tampil Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris',
        'late_after_minutes' => 15,
    ]);
    DoctorBranch::factory()->for($doctor)->for($branch)->create();

    $page = visit('/admin/doctors');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Dokter')
            ->assertSeeIn("@doctor-{$doctor->id}", 'drg. Nama Tampil Yang Sangat Panjang')
            ->assertSeeIn("@doctor-{$doctor->id}", 'Cabang Dengan Nama Yang Cukup Panjang')
            ->assertSeeIn("@doctor-{$doctor->id}", '15 menit')
            ->assertSeeIn("@doctor-{$doctor->id}-assistants", '0');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(doctorHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="add-doctor-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        // [D-402] Digabung dari kasus ponsel: di bawah 768px tabel menjadi daftar dua baris tanpa header terlihat.
        if ($width < 768) {
            expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"doctor-{$doctor->id}\"]').getBoundingClientRect().height"))
                ->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        $page->click('@add-doctor-button')->assertPresent('[role="dialog"]');
        expect($page->script(doctorHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"branch-option-{$branch->id}\"]').closest('div').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
    }
});
