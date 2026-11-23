<?php

use App\Enums\AccountStatus;
use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/**
 * ACCESS-08, ACCESS-09, OPS-05; halaman `admin/users` bagian B MT-T8.3-01 (D-214): cari (nama/HP) + filter role + paginasi
 * 20/halaman (kontrak D-213 g), chip role, sheet "Ubah role dan izin", dialog nonaktifkan/aktifkan kembali. Harapan dari
 * design/06 §5 (+ catatan D-213), design/04 §2.1/§7.1/§8, design/07 §2/§4/§5, kontrak D-213 (03-system-design §2.2) dan
 * jawaban orchestrator D-214 (a)–(g). Fitur halaman versi awal tetap di UserManagementFlowTest (D-111: file baru).
 */
function uamSuperadmin(array $attributes = []): User
{
    $admin = User::factory()->withCurrentConsent()->create(['name' => 'Rina Superadmin', ...$attributes]);
    $admin->assignRole('superadmin');
    test()->actingAs($admin);

    return $admin;
}

function uamUser(string $name, array|string $roles, string $phone, array $attributes = []): User
{
    $user = User::factory()->create(['name' => $name, 'phone' => $phone, ...$attributes]);
    $user->assignRole($roles);

    return $user;
}

function uamPage(int $width = 1440, string $path = '/admin/users'): mixed
{
    return visit($path)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function uamHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/** Nama pada baris tabel/daftar, urut tampilan. */
function uamRowNames(mixed $page): array
{
    return $page->script('() => [...document.querySelectorAll(\'[data-test="user-table"] tbody tr\')].map((tr) => tr.querySelector("td").textContent.trim())');
}

/** Jeda 0,3 dtk agar Select siap dibuka setelah kunjungan Inertia (pola StaffReportsIndexTest). */
function uamPickRole(mixed $page, string $label): mixed
{
    return $page->wait(0.3)->click('#user-role-filter')->click('[role="option"]:has-text("'.$label.'")');
}

function uamMenuItems(mixed $page, int $userId): array
{
    $page->click("@user-{$userId}-menu");

    return $page->script('() => [...document.querySelectorAll(\'[role="menu"] [role="menuitem"]\')].map((item) => item.textContent.trim())');
}

it('ACCESS-08, D-214 a: bar cari berlabel + filter Role + total di atas tabel; satu tombol utama tetap "Tambah pengguna"', function () {
    uamSuperadmin();
    uamUser('Budi Pasien', 'patient', '628111222333');

    uamPage()
        ->assertSeeIn('label[for="user-search"]', 'Cari pengguna')
        ->assertAttribute('#user-search', 'placeholder', 'Nama atau nomor HP')
        ->assertAttribute('#user-search', 'type', 'search')
        ->assertSeeIn('form[role="search"] button[type="submit"]', 'Cari')
        ->assertSeeIn('label[for="user-role-filter"]', 'Role')
        ->assertSeeIn('#user-role-filter', 'Semua role')
        ->assertSeeIn('@user-count', '2 pengguna')
        ->assertCount('main button[data-slot="button"][class*="bg-primary"]', 1)
        ->assertSeeIn('@add-user-button', 'Tambah pengguna');
});

it('ACCESS-08, D-213 g, D-214 a: cari nama atau nomor HP mengubah URL dan daftar; hasil kosong menampilkan tabel dengan judul tetap dan satu baris kalimat', function () {
    uamSuperadmin();
    $budi = uamUser('Budi Pasien', 'patient', '628135555001');
    $citra = uamUser('Citra Asisten', 'assistant', '628136666002');

    $page = uamPage();
    expect(uamRowNames($page))->toHaveCount(3);

    $page->fill('#user-search', 'budi')->press('form[role="search"] button[type="submit"]')
        ->assertQueryStringHas('q', 'budi')
        ->assertSeeIn('@user-count', '1 pengguna')
        ->assertPresent("@user-{$budi->id}")
        ->assertMissing("@user-{$citra->id}");
    expect(uamRowNames($page))->toBe(['Budi Pasien']);

    // Kata kunci angka dicocokkan ke nomor HP ternormalisasi (awalan 0 → 62).
    $page->fill('#user-search', '0813 6666')->keys('#user-search', ['Enter'])
        ->assertQueryStringHas('q', '0813 6666')
        ->assertPresent("@user-{$citra->id}")
        ->assertMissing("@user-{$budi->id}");

    $page->fill('#user-search', 'tidak-ada-nama-ini')->press('form[role="search"] button[type="submit"]')
        ->assertSeeIn('@user-empty', 'Tidak ada pengguna yang cocok. Periksa kata kunci atau pilih Semua role.')
        ->assertSeeIn('@user-count', '0 pengguna')
        ->assertPresent('[data-test="user-table"] tbody tr [data-test="user-empty"]')
        ->assertNoJavaScriptErrors();
});

it('ACCESS-08, D-213 g, D-214 a: filter role langsung mengubah URL dan daftar, ikut membawa kata kunci; "Semua role" menghapusnya', function () {
    uamSuperadmin();
    $assistant = uamUser('Citra Asisten', 'assistant', '628136666002');
    $doctor = uamUser('Dedi Dokter', 'doctor', '628137777003');
    $patient = uamUser('Eka Pasien', 'patient', '628138888004');

    $page = uamPage();
    uamPickRole($page, 'Asisten')
        ->assertQueryStringHas('role', 'assistant')
        ->assertSeeIn('#user-role-filter', 'Asisten')
        ->assertPresent("@user-{$assistant->id}")
        ->assertMissing("@user-{$doctor->id}")
        ->assertMissing("@user-{$patient->id}")
        ->assertSeeIn('@user-count', '1 pengguna');

    $page->fill('#user-search', 'zzz')->press('form[role="search"] button[type="submit"]')
        ->assertQueryStringHas('role', 'assistant')
        ->assertQueryStringHas('q', 'zzz')
        ->assertSeeIn('@user-empty', 'Tidak ada pengguna yang cocok.');

    $page->fill('#user-search', '')->press('form[role="search"] button[type="submit"]')->assertQueryStringMissing('q');
    uamPickRole($page, 'Semua role')
        ->assertQueryStringMissing('role')
        ->assertPresent("@user-{$doctor->id}");
});

it('ACCESS-08, D-213 g, D-214 a: paginasi 20 per halaman dengan rentang, Sebelumnya/Berikutnya, dan page di URL', function () {
    uamSuperadmin();
    User::factory()->count(25)->create();

    $page = uamPage();
    expect(uamRowNames($page))->toHaveCount(20);
    $page->assertSeeIn('@user-count', '26 pengguna')
        ->assertSeeIn('[data-test="user-pagination"] [data-slot="pagination-range"]', '1–20 dari 26')
        ->assertAttribute('[data-test="user-pagination"]', 'aria-label', 'Halaman daftar pengguna')
        ->assertAttribute('[data-test="user-pagination"] div > :first-child', 'aria-disabled', 'true');

    $page->click('[data-test="user-pagination"] div > :last-child')->assertQueryStringHas('page', '2')
        ->assertSeeIn('[data-test="user-pagination"] [data-slot="pagination-range"]', '21–26 dari 26')
        ->assertAttribute('[data-test="user-pagination"] div > :last-child', 'aria-disabled', 'true');
    expect(uamRowNames($page))->toHaveCount(6);

    $page->click('[data-test="user-pagination"] div > :first-child')->assertSeeIn('[data-test="user-pagination"] [data-slot="pagination-range"]', '1–20 dari 26');
    expect(uamRowNames(visit('/admin/users?role=superadmin')->resize(1440, 900)->refresh()))->toHaveCount(1);
});

it('ACCESS-08, D-81, D-214 a: chip role berlabel glossary per role; dokter/pasien tetap tampil sebagai chip', function () {
    uamSuperadmin();
    $staff = uamUser('Citra Petugas', ['doctor', 'assistant', 'patient'], '628136666002');

    $page = uamPage()
        ->assertSeeIn("@user-{$staff->id}-roles", 'Dokter')
        ->assertSeeIn("@user-{$staff->id}-roles", 'Asisten')
        ->assertSeeIn("@user-{$staff->id}-roles", 'Pasien');
    expect($page->script("() => document.querySelectorAll('[data-test=\"user-{$staff->id}-roles\"] [data-slot=\"badge\"]').length"))->toBe(3);
});

it('ACCESS-08, ACCESS-09, D-213, D-214 b: menu baris Superadmin berisi tiga item berurutan; tanpa tombol di akun sendiri; pemegang users.manage non-Admin hanya Reset password dan Nonaktifkan, tanpa menu di baris Superadmin', function () {
    $admin = uamSuperadmin();
    $active = uamUser('Citra Petugas', 'assistant', '628136666002');
    $inactive = uamUser('Dedi Nonaktif', 'assistant', '628137777003', ['account_status' => AccountStatus::Inactive]);

    $page = uamPage()->assertMissing("@user-{$admin->id}-menu");
    expect(uamMenuItems($page, $active->id))->toBe(['Ubah role dan izin', 'Reset password', 'Nonaktifkan']);
    $page->keys('[role="menu"]', ['Escape']);
    expect(uamMenuItems($page, $inactive->id))->toBe(['Ubah role dan izin', 'Reset password', 'Ganti nomor HP', 'Aktifkan kembali']);

    // Pemegang users.manage lewat izin langsung, D-220 (1): reset dan nonaktifkan boleh, ubah role dan izin 403.
    // D-244 (3): bukan role admin (Admin tanpa cabang ditolak gerbang); pelaku non-Admin tanpa role (P4).
    $actor = User::factory()->withCurrentConsent()->create(['name' => 'Fajar Admin']);
    $actor->givePermissionTo('users.manage');
    test()->actingAs($actor);

    $page = uamPage();
    expect(uamMenuItems($page, $active->id))->toBe(['Reset password', 'Nonaktifkan']);
    $page->assertMissing("@user-{$admin->id}-menu");
});

it('ACCESS-08, ACCESS-09, D-213, D-214 c: sheet role dan izin — dokter/pasien tercentang tapi terkunci, simpan menampilkan toast, chip dan izin berubah', function () {
    uamSuperadmin();
    // Cabang dibuat sebelum halaman dimuat: `branch_options` datang dari props.
    $branchA = Branch::factory()->create(['name' => 'Cabang Alpha']);
    $branchB = Branch::factory()->create(['name' => 'Cabang Beta']);
    $target = uamUser('Citra Petugas', ['patient', 'assistant'], '628136666002');
    $target->givePermissionTo('reports.view');

    $page = uamPage()
        ->click("@user-{$target->id}-menu")->click('Ubah role dan izin')
        ->assertSeeIn('[role="dialog"]', 'Ubah role dan izin Citra Petugas')
        ->assertSeeIn('[role="dialog"] fieldset:nth-of-type(1) legend', 'Role')
        ->assertSeeIn('[role="dialog"] fieldset:nth-of-type(2) legend', 'Izin tambahan')
        ->assertSeeIn('[role="dialog"]', 'Role Dokter dan Pasien tidak dapat diubah dari halaman ini.')
        ->assertSeeIn('[role="dialog"]', 'Izin klinis tidak dapat diberikan dari halaman ini.')
        ->assertAttribute('@role-option-patient', 'aria-checked', 'true')
        ->assertAttribute('@role-option-patient', 'data-disabled', '')
        ->assertAttribute('@role-option-assistant', 'aria-checked', 'true')
        ->assertAttribute('@role-option-admin', 'aria-checked', 'false')
        ->assertMissing('@role-option-doctor')
        ->assertCount('[role="dialog"] [data-test^="permission-option-"]', 13)
        ->assertAttribute('[data-test="permission-option-reports.view"]', 'aria-checked', 'true')
        ->assertSeeIn('@save-access-button', 'Simpan')
        ->assertSeeIn('@cancel-access-button', 'Kembali');

    // D-242 butir 1–2, D-244: Admin dicentang → grup Cabang muncul, Izin tambahan diganti catatan, izin lama dilepas saat simpan.
    $page->click('@role-option-admin')
        ->assertSeeIn('[role="dialog"] fieldset:nth-of-type(2) legend', 'Cabang')
        ->assertSeeIn('[role="dialog"]', 'Admin hanya mengelola cabang yang dipilih. Pilih minimal satu cabang.')
        ->assertSeeIn('[role="dialog"]', 'Admin tidak menerima izin tambahan. Izin Admin mengikuti paket role dan cabangnya.')
        ->assertMissing('[data-test="permission-option-reports.view"]')
        ->assertAttribute('@role-option-superadmin', 'data-disabled', '')
        ->click("@branch-option-{$branchB->id}")->click("@branch-option-{$branchA->id}")
        ->press('@save-access-button')
        ->assertSee('Role dan izin Citra Petugas berhasil disimpan.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("@user-{$target->id}-roles", 'Admin')
        ->assertSeeIn("@user-{$target->id}-roles", 'Pasien')
        ->assertSeeIn("@user-{$target->id}-branches", 'Cabang Alpha')
        ->assertSeeIn("@user-{$target->id}-branches", 'Cabang Beta')
        ->assertNoJavaScriptErrors();

    $target->refresh();
    expect($target->getRoleNames()->sort()->values()->all())->toBe(['admin', 'assistant', 'patient'])
        ->and($target->getDirectPermissions()->pluck('name')->all())->toBe([])
        ->and($target->adminBranches()->orderBy('branches.id')->pluck('branches.name')->all())->toBe(['Cabang Alpha', 'Cabang Beta']);
    $log = Activity::query()->where('description', 'update_user_access')->sole();
    expect($log->properties['after']['branches'])->toBe([['id' => $branchA->id, 'name' => 'Cabang Alpha'], ['id' => $branchB->id, 'name' => 'Cabang Beta']]);
});

it('ACCESS-09, D-242 (1), D-244, design/04 §2.1: Admin tanpa cabang — galat di grup Cabang terhubung aria-describedby, fokus ke kotak pertama, tidak menyimpan', function () {
    uamSuperadmin();
    Branch::factory()->create(['name' => 'Cabang Alpha']);
    $target = uamUser('Citra Petugas', 'assistant', '628136666002');
    DoctorAssistantAssignment::factory()->create(['doctor_id' => Doctor::factory(), 'assistant_user_id' => $target->id, 'status' => AssignmentStatus::Active]);

    uamPage()->click("@user-{$target->id}-menu")->click('Ubah role dan izin')
        ->click('@role-option-admin')->press('@save-access-button')
        ->assertSeeIn('#branch_ids-error', 'Pilih minimal satu cabang untuk Admin.')
        ->assertAttribute('#branch_ids', 'aria-invalid', 'true')
        ->assertScript('document.getElementById("branch_ids").getAttribute("aria-describedby").split(" ").includes("branch_ids-error")', true)
        ->assertScript('document.activeElement.id', 'branch_ids')
        ->assertPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect($target->refresh()->hasRole('admin'))->toBeFalse();
    $this->assertDatabaseCount('activity_log', 0);
});

it('NFR-01, design/03 §6, design/04 §8, design/07 §5: sheet Admin + cabang dan chip cabang tanpa scroll horizontal di 390/768/1440, kotak cabang bertarget sentuh, fokus keyboard bercincin', function () {
    uamSuperadmin();
    $branches = collect(['Cabang Alpha Dengan Nama Sangat Panjang Untuk Menguji Tata Letak Sheet', 'Cabang Beta'])
        ->map(fn (string $name): Branch => Branch::factory()->create(['name' => $name]));
    $admin = uamUser('Nama Admin Yang Sangat Panjang Untuk Menguji Tata Letak Baris Daftar Pengguna', 'admin', '628136666003');
    $admin->adminBranches()->attach($branches->pluck('id')->all());
    $inactive = Branch::factory()->create(['name' => 'Cabang Tutup', 'is_active' => false]);
    $admin->adminBranches()->attach($inactive->id);

    $page = visit('/admin/users');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script(uamHorizontalScroll()))->toBeFalse("lebar {$width}");
        $page->assertSeeIn("@user-{$admin->id}-branches", 'Cabang Beta');

        $page->click("@user-{$admin->id}-menu")->click('Ubah role dan izin')->assertPresent('[role="dialog"]')
            ->assertSeeIn('[role="dialog"]', 'Cabang Tutup (nonaktif)')
            ->assertSeeIn('[role="dialog"]', 'Cabang nonaktif tetap terkait dan tidak dapat diubah dari sini.');
        expect($page->script(uamHorizontalScroll()))->toBeFalse("lebar {$width} sheet")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"branch-option-{$branches[1]->id}\"]').closest(\"div\").getBoundingClientRect().height)"))->toBeGreaterThanOrEqual(44, "lebar {$width}");
        $page->assertScript('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }', true);
        $page->script("() => document.querySelector('[data-test=\"branch-option-{$branches[1]->id}\"]').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
        $page->screenshot(filename: "mt-t10-2-02-sheet-admin-{$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
        $page->screenshot(filename: "mt-t10-2-02-users-{$width}");
    }
});

it('ACCESS-08, D-213, design/04 §2.1: galat 422 role tampil di bawah fieldset Role dengan fokus ke kotak pertama; sheet tetap terbuka', function () {
    uamSuperadmin();
    $assistant = uamUser('Citra Asisten', 'assistant', '628136666002');
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => Doctor::factory(), 'assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Active,
    ]);

    uamPage()->click("@user-{$assistant->id}-menu")->click('Ubah role dan izin')
        ->click('@role-option-assistant')->press('@save-access-button')
        ->assertSeeIn('#roles-error', 'Asisten ini masih memiliki penugasan aktif. Minta dokter mencabutnya lebih dulu.')
        ->assertAttribute('#roles', 'aria-invalid', 'true')
        ->assertScript('document.getElementById("roles").getAttribute("aria-describedby").split(" ").includes("roles-error")', true)
        ->assertScript('document.activeElement.id', 'roles')
        ->assertPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect($assistant->refresh()->getRoleNames()->all())->toBe(['assistant']);
});

it('ACCESS-08, OPS-05, D-213, D-214 d: dialog nonaktifkan mengubah badge dan menampilkan toast; aktifkan kembali memulihkannya', function () {
    uamSuperadmin();
    $target = uamUser('Citra Petugas', 'assistant', '628136666002');

    $page = uamPage()->click("@user-{$target->id}-menu")->click('Nonaktifkan')
        ->assertSeeIn('[role="dialog"]', 'Nonaktifkan akun Citra Petugas?')
        ->assertSeeIn('[role="dialog"]', 'Akun ini tidak akan bisa masuk dan semua sesi masuknya diakhiri. Data dan riwayatnya tetap tersimpan.')
        ->assertSeeIn('@confirm-status-button', 'Nonaktifkan akun')
        ->assertSeeIn('@cancel-status-button', 'Kembali')
        ->assertScript('document.activeElement.dataset.test', 'cancel-status-button');

    $page->press('@confirm-status-button')
        ->assertSee('Akun Citra Petugas dinonaktifkan.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("@user-{$target->id}-status", 'Nonaktif')
        ->assertScript('document.activeElement.dataset.test', "user-{$target->id}-menu");
    expect($target->refresh()->account_status)->toBe(AccountStatus::Inactive);

    $page->click("@user-{$target->id}-menu")->click('Aktifkan kembali')
        ->assertSeeIn('[role="dialog"]', 'Aktifkan kembali akun Citra Petugas?')
        ->assertSeeIn('[role="dialog"]', 'Akun ini dapat masuk lagi dengan password yang sama.')
        ->press('@confirm-status-button')
        ->assertSee('Akun Citra Petugas diaktifkan kembali.')
        ->assertSeeIn("@user-{$target->id}-status", 'Aktif')
        ->assertNoJavaScriptErrors();
    expect($target->refresh()->account_status)->toBe(AccountStatus::Active);
});

it('ACCESS-08, D-213, D-214 d: menonaktifkan dokter berpendaftaran belum selesai ditolak dengan alert di dalam dialog, tanpa toast', function () {
    uamSuperadmin();
    $doctorUser = User::factory()->doctor()->create(['name' => 'drg. Rina']);
    $doctorUser->assignRole('doctor');
    $session = AppointmentSession::factory()->create([
        'doctor_id' => Doctor::query()->where('user_id', $doctorUser->id)->sole()->id,
        'starts_at' => now('UTC')->addDay(), 'ends_at' => now('UTC')->addDay()->addHours(4),
    ]);
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::Registered]);

    uamPage()->click("@user-{$doctorUser->id}-menu")->click('Nonaktifkan')
        ->press('@confirm-status-button')
        ->assertSeeIn('@user-status-error', 'Dokter ini masih memiliki pendaftaran pada sesi yang belum selesai.')
        ->assertPresent('[role="dialog"]')
        ->assertDontSee('dinonaktifkan.')
        ->assertNoJavaScriptErrors();

    expect($doctorUser->refresh()->account_status)->toBe(AccountStatus::Active);
});

it('08-testing §5A, design/07 §5, D-114: menu, sheet, dan dialog bisa dikerjakan dengan keyboard; fokus kembali ke menu baris dengan cincin fokus', function () {
    uamSuperadmin();
    $target = uamUser('Citra Petugas', 'assistant', '628136666002');

    $page = uamPage();
    $page->script("() => document.querySelector('[data-test=\"user-{$target->id}-menu\"]').focus()");
    $page->keys("@user-{$target->id}-menu", ['Enter'])->assertSeeIn('[role="menu"]', 'Ubah role dan izin');
    // keys() memfokuskan elemen sasaran lebih dulu; tekan di body agar fokus tetap di item menu (pola ManualPasswordResetFlowTest).
    // Huruf "u" = pencarian ketik bawaan menu Radix → "Ubah role dan izin".
    $page->keys('html > body', ['u'])->assertScript('document.activeElement.textContent', 'Ubah role dan izin');
    $page->keys('html > body', ['Enter'])->assertSeeIn('[role="dialog"]', 'Ubah role dan izin Citra Petugas');

    for ($i = 0; $i < 20; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "user-{$target->id}-menu");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys("@user-{$target->id}-menu", ['Enter']);
    $page->keys('html > body', ['n'])->assertScript('document.activeElement.textContent', 'Nonaktifkan');
    $page->keys('html > body', ['Enter'])->assertSeeIn('[role="dialog"]', 'Nonaktifkan akun Citra Petugas?')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "user-{$target->id}-menu");
    expect($target->refresh()->account_status)->toBe(AccountStatus::Active);
});

it('NFR-01, design/03 §6, design/04 §1/§7.1/§8: tanpa scroll horizontal, satu h1, kontrol cari/filter/menu bertarget sentuh, sheet dan dialog muat layar di 390/768/1440', function () {
    uamSuperadmin();
    $long = uamUser('Nama Pengguna Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris Daftar Pengguna', ['doctor', 'assistant'], '628136666002'); // D-244: Admin diuji di tes sheet Admin + cabang (kotak izin disembunyikan untuk Admin)
    User::factory()->count(22)->create();

    $page = visit('/admin/users');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $touch = $width < 768 ? 44 : 40;

        expect($page->script(uamHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector("#user-search").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($touch, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector("#user-role-filter").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($touch, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="user-pagination"] div > :last-child\').getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($touch, "lebar {$width}")
            ->and($page->script("() => document.querySelector('[data-test=\"user-{$long->id}-menu\"]').offsetHeight"))->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");
        if ($width < 768) {
            expect($page->script('() => getComputedStyle(document.querySelector("[data-test=\"user-table\"] thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"user-{$long->id}\"]').getBoundingClientRect().height"))->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        $page->click("@user-{$long->id}-menu")->click('Ubah role dan izin')->assertPresent('[role="dialog"]');
        expect($page->script(uamHorizontalScroll()))->toBeFalse("lebar {$width} sheet")
            ->and($page->script('() => document.querySelector(\'[data-test="save-access-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($touch, "lebar {$width} sheet")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="permission-option-reports.view"]\').closest("div").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual(44, "lebar {$width} sheet");
        // assertScript diulang otomatis: sheet dari kanan masih bergeser (animasi) sesaat setelah muncul.
        $page->assertScript('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }', true);
        $page->screenshot(filename: "mt-t8-3-01b-sheet-{$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

        // offsetHeight: dialog masuk dengan zoom-in-95, getBoundingClientRect mengecil selama animasi.
        $page->click("@user-{$long->id}-menu")->click('Nonaktifkan')->assertPresent('[role="dialog"]');
        expect($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width} dialog")
            ->and($page->script('() => document.querySelector(\'[data-test="confirm-status-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($touch, "lebar {$width} dialog");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
        $page->screenshot(filename: "mt-t8-3-01b-users-{$width}");
    }
});
