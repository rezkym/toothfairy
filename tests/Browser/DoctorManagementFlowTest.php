<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\TemporaryPassword;

/**
 * SCHED-02, ACCESS-08/09; halaman `admin/doctors` (design/06 §5, teks D-79), tabel & daftar
 * design/04 §7.1 + design/03 §6, sheet design/04 §8.2, field design/04 §2.1, menu design/03 §2.1,
 * kontrak D-78 (03-system-design §2.2).
 */
const DOCTOR_SIDEBAR = '[data-sidebar="sidebar"]';
const DOCTOR_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-doctors"]';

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

it('SCHED-02, D-79: h1, judul halaman, tombol utama, dan kolom tabel dokter', function () {
    doctorAdmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 17]);
    DoctorBranch::factory()->for($doctor)->for($branch)->create();
    DoctorAssistantAssignment::factory()->for($doctor)->for($branch)->create(['status' => AssignmentStatus::Active]);
    $accountName = $doctor->user()->firstOrFail()->name;

    doctorPage()
        ->assertTitleContains('Dokter')
        ->assertScript('document.querySelector("main h1").textContent', 'Dokter')
        ->assertSeeIn('@add-doctor-button', 'Tambah dokter')
        ->assertSeeIn('[data-test="doctor-table"] thead', 'Nama')
        ->assertSeeIn('[data-test="doctor-table"] thead', 'Cabang')
        ->assertSeeIn('[data-test="doctor-table"] thead', 'Toleransi keterlambatan')
        ->assertSeeIn('[data-test="doctor-table"] thead', 'Asisten')
        ->assertSeeIn("@doctor-{$doctor->id}", 'drg. Heidi Mariska')
        ->assertSeeIn("@doctor-{$doctor->id}", $accountName)
        ->assertSeeIn("[data-test=\"doctor-{$doctor->id}\"] [data-slot=\"badge\"]", 'Cabang Cempaka')
        ->assertSeeIn("@doctor-{$doctor->id}", '17 menit')
        ->assertSeeIn("@doctor-{$doctor->id}-assistants", '1')
        ->assertDontSee('Belum ada dokter.');
});

it('SCHED-02, D-78, D-79: toleransi kosong tampil "Belum diatur", dokter tanpa cabang aktif tampil "—", asisten 0', function () {
    doctorAdmin();
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Baru', 'late_after_minutes' => null]);

    doctorPage()
        ->assertSeeIn("@doctor-{$doctor->id}", 'Belum diatur')
        ->assertSeeIn("@doctor-{$doctor->id}-branches", '—')
        ->assertSeeIn("@doctor-{$doctor->id}-assistants", '0');
});

it('SCHED-02, D-79: dokter bercabang banyak menampilkan satu chip per cabang aktif', function () {
    doctorAdmin();
    $first = Branch::factory()->create(['name' => 'Cabang Satu']);
    $second = Branch::factory()->create(['name' => 'Cabang Dua']);
    $doctor = Doctor::factory()->create();
    DoctorBranch::factory()->for($doctor)->for($first)->create();
    DoctorBranch::factory()->for($doctor)->for($second)->create();

    $page = doctorPage();

    $page->assertSeeIn("@doctor-{$doctor->id}-branches", 'Cabang Satu')
        ->assertSeeIn("@doctor-{$doctor->id}-branches", 'Cabang Dua');
    expect($page->script("() => document.querySelectorAll('[data-test=\"doctor-{$doctor->id}-branches\"] [data-slot=\"badge\"]').length"))->toBe(2);
});

it('SCHED-02, D-79: daftar kosong menampilkan kalimat state kosong dan tombol utama tetap ada', function () {
    doctorAdmin();

    doctorPage()
        ->assertSee('Belum ada dokter. Tambah dokter agar pasien bisa mendaftar ke jadwalnya.')
        ->assertSeeIn('@add-doctor-button', 'Tambah dokter');
});

it('SCHED-02, D-79: sheet tambah berisi judul, label field, bantuan, daftar cabang aktif, Simpan + Kembali', function () {
    doctorAdmin();
    $active = Branch::factory()->create(['name' => 'Cabang Aktif']);
    Branch::factory()->create(['name' => 'Cabang Mati', 'is_active' => false]);

    doctorPage()
        ->click('@add-doctor-button')
        ->assertSeeIn('[role="dialog"]', 'Tambah dokter')
        ->assertSeeIn('label[for="name"]', 'Nama lengkap')
        ->assertDontSeeIn('label[for="name"]', '(opsional)')
        ->assertSeeIn('label[for="phone"]', 'Nomor HP')
        ->assertSeeIn('#phone-help', 'Contoh: 0812 3456 7890')
        ->assertAttribute('#phone', 'inputmode', 'tel')
        ->assertSeeIn('label[for="display_name"]', 'Nama tampil')
        ->assertSeeIn('#display_name-help', 'Nama yang dilihat pasien, mis. drg. Heidi Mariska')
        ->assertSeeIn('label[for="speciality"]', 'Spesialisasi (opsional)')
        ->assertSeeIn('[role="dialog"] legend', 'Cabang praktik')
        ->assertSeeIn('[role="dialog"] fieldset', 'Cabang Aktif')
        ->assertDontSeeIn('[role="dialog"] fieldset', 'Cabang Mati')
        ->assertAttribute("@branch-option-{$active->id}", 'aria-checked', 'false')
        ->assertSeeIn('@save-doctor-button', 'Simpan')
        ->assertSeeIn('@cancel-doctor-button', 'Kembali')
        ->assertSeeIn('[role="dialog"] button .sr-only', 'Tutup')
        ->assertDontSeeIn('[role="dialog"]', 'Password')
        ->assertDontSeeIn('[role="dialog"]', TemporaryPassword::VALUE);
});

it('SCHED-02, D-79: tanpa cabang aktif sheet menampilkan pesan dan tombol Simpan tetap ada', function () {
    doctorAdmin();

    doctorPage()
        ->click('@add-doctor-button')
        ->assertSeeIn('[role="dialog"]', 'Belum ada cabang aktif. Tambah cabang dulu.')
        ->assertSeeIn('@save-doctor-button', 'Simpan');
});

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

it('SCHED-02, design/04 §2.1: galat tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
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

it('SCHED-02, design/04 §2.1: galat cabang saja memindahkan fokus ke kotak centang cabang pertama', function () {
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

it('design/07 §5: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Tambah dokter', function () {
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

it('08-testing §5A: keyboard — Spasi memilih cabang, Enter di field mengirim form, fokus kembali ke pemicu', function () {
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

it('NFR-01, design/03 §6, design/04 §1: tanpa scroll horizontal, satu h1, field tetap terlihat, target sentuh sesuai lebar', function () {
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

        $page->click('@add-doctor-button')->assertPresent('[role="dialog"]');
        expect($page->script(doctorHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"branch-option-{$branch->id}\"]').closest('div').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
    }
});

it('NFR-01, design/03 §6: di ponsel tabel menjadi daftar dua baris tanpa header terlihat', function () {
    doctorAdmin();
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Ponsel']);

    $page = doctorPage(390);

    expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute')
        ->and($page->script("() => document.querySelector('[data-test=\"doctor-{$doctor->id}\"]').getBoundingClientRect().height"))
        ->toBeGreaterThanOrEqual(64);
});

it('ACCESS-08, design/03 §2.1, D-79: grup Administrasi berisi Pengguna, Cabang, lalu Dokter, Dokter aktif di halamannya (D-81)', function () {
    doctorAdmin();

    doctorPage()
        ->assertSeeIn(DOCTOR_SIDEBAR, 'Administrasi')
        ->assertSeeIn(DOCTOR_NAV, 'Dokter')
        ->assertCount(DOCTOR_NAV, 1)
        ->assertAttribute(DOCTOR_NAV, 'href', '/admin/doctors')
        ->assertAttribute('[data-sidebar="sidebar"] [data-active="true"][data-test^="nav-"]', 'data-test', 'nav-admin-doctors')
        ->assertSeeIn(DOCTOR_SIDEBAR, 'Audit log');

    // D-262 [lama: urutan datar ..., nav-admin-audit-log, nav-admin-whatsapp — diubah atas izin D-254 c]: Dokter anak Cabang;
    // Kondisi gigi, Teks persetujuan, WhatsApp anak Pengaturan sistem; Audit log item tingkat atas terakhir. Induk yang tertutup dibuka dulu.
    $adminPage = visit('/admin/doctors')->resize(1440, 900)->refresh();
    $adminPage->script('() => document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test$="-toggle"][aria-expanded="false"]\').forEach((button) => button.click())');
    $order = $adminPage->script('() => [...document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test^="nav-admin-"]\')].map((el) => el.dataset.test).filter((id) => !id.endsWith("-toggle"))');
    expect($order)->toBe(['nav-admin-users', 'nav-admin-branches', 'nav-admin-doctors', 'nav-admin-settings', 'nav-admin-tooth-conditions', 'nav-admin-consent-texts', 'nav-admin-whatsapp', 'nav-admin-audit-log']);
});

it('ACCESS-08: menu Dokter di sidebar membuka halaman dokter', function () {
    doctorAdmin();

    visit('/dashboard')->resize(1440, 900)->refresh()
        // D-262: anak muncul setelah induknya dibuka (lama: langsung diklik).
        ->click('[data-sidebar="sidebar"] [data-test="nav-admin-branches-toggle"]')
        ->click(DOCTOR_NAV)
        ->assertPathIs('/admin/doctors')
        ->assertNoJavaScriptErrors();
});

it('ACCESS-08, ACCESS-09, D-79: menu Dokter tampil hanya bila izin branches.manage dimiliki', function (string $role, bool $explicitPermission, bool $visible) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);

    if ($explicitPermission) {
        $user->givePermissionTo('branches.manage');
    }

    $this->actingAs($user);
    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    if ($visible) {
        $page->assertSeeIn(DOCTOR_NAV, 'Dokter');
    } else {
        $page->assertMissing(DOCTOR_NAV);
    }
})->with([
    'pasien' => ['patient', false, false],
    'asisten' => ['assistant', false, false],
    'dokter' => ['doctor', false, false],
    'admin tanpa izin' => ['admin', false, false],
    // D-244 (3): Admin tanpa cabang ditolak gerbang, izin props kosong → menu tidak tampil walau diberi izin eksplisit.
    'admin berizin eksplisit' => ['admin', true, false],
]);
