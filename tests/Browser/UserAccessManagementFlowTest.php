<?php

use App\Enums\AccountStatus;
use App\Models\Branch;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/**
 * ACCESS-08, ACCESS-09, OPS-05; halaman `admin/users` bagian B MT-T8.3-01 (D-214): cari (nama/HP) + filter role + paginasi
 * 20/halaman (kontrak D-213 g), chip role, sheet "Ubah role dan izin", dialog nonaktifkan/aktifkan kembali. Harapan dari
 * domains/02-access-organization/ui.md §2.3 (+ catatan D-213), design/04-components/01-buttons-forms.md §3, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/04-components/05-overlays-feedback.md §1 dan §2, design/05-ux-writing.md §4 dan §8, design/06-accessibility.md §Fokus keyboard, kontrak D-213 (domains/02-access-organization/backend.md §1) dan
 * jawaban orchestrator D-214 (a)–(g). Fitur halaman versi awal tetap di UserManagementFlowTest (D-111: file baru).
 * [D-402] Bar atas, chip role, isi menu baris, galat klien di sheet akses, dan alert dialog nonaktifkan dipindah ke Vitest
 * (`pages/admin/users`, `user-table`, `user-access-branches`, `user-access-sheet`, `user-status-dialog`) dan Feature.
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

// D-291, D-294: rentang di baris bawah tabel; tombol paginasi di `user-pagination`.
const UAM_RANGE = '[data-test="user-pagination"] [data-slot="pagination-range"]';
const UAM_PAGINATION = '[data-test="user-pagination"]';

function uamHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/** Nama pada baris tabel/daftar, urut tampilan. */
function uamRowNames(mixed $page): array
{
    return $page->script('() => [...document.querySelectorAll(\'[data-test="user-table"] tbody tr\')].map((tr) => tr.querySelector("td").textContent.trim())');
}

/**
 * Memilih opsi filter [D-402; 06-testing-pola-browser.md §Penantian: tanpa jeda tetap: tunggu keadaan, bukan jeda]. Radix Select menulis `data-state="closed"` pada
 * pemicu sejak dipasang, jadi syarat itu sendirian sudah benar sebelum apa pun terjadi dan tidak menunggu transisi.
 * Yang ditunggu di sini: pemicu ada, tertutup, DAN daftar pilihan (`[role="listbox"]`, dirender di portal) sudah hilang
 * dari DOM, yakni animasi keluar pilihan sebelumnya selesai. `assertScript` mengulang sampai benar. Selesainya
 * kunjungan Inertia dijaga pemanggil lewat `assertQueryStringHas/Missing` sebelum pilihan berikutnya.
 */
function uamPickRole(mixed $page, string $label): mixed
{
    return $page->assertScript('() => document.querySelector("#user-role-filter")?.getAttribute("data-state") === "closed" && document.querySelector(\'[role="listbox"]\') === null', true)
        ->click('#user-role-filter')->click('[role="option"]:has-text("'.$label.'")');
}

it('ACCESS-08, D-213 g, D-214 a, D-287, D-288: cari nama atau nomor HP (otomatis atau Enter) mengubah URL dan daftar; hasil kosong menampilkan tabel dengan judul tetap dan satu baris kalimat', function () {
    uamSuperadmin();
    $budi = uamUser('Budi Pasien', 'patient', '628135555001');
    $citra = uamUser('Citra Asisten', 'assistant', '628136666002');

    $page = uamPage();
    expect(uamRowNames($page))->toHaveCount(3);

    // D-287: tanpa tombol "Cari"; kata cari terkirim otomatis setelah berhenti mengetik.
    $page->fill('#user-search', 'budi')
        ->assertQueryStringHas('q', 'budi')
        ->assertSeeIn(UAM_RANGE, '1–1 dari 1')
        ->assertPresent("@user-{$budi->id}")
        ->assertMissing("@user-{$citra->id}");
    expect(uamRowNames($page))->toBe(['Budi Pasien']);

    // Kata kunci angka dicocokkan ke nomor HP ternormalisasi (awalan 0 → 62).
    $page->fill('#user-search', '0813 6666')->keys('#user-search', ['Enter'])
        ->assertQueryStringHas('q', '0813 6666')
        ->assertPresent("@user-{$citra->id}")
        ->assertMissing("@user-{$budi->id}");

    $page->fill('#user-search', 'tidak-ada-nama-ini')
        ->assertQueryStringHas('q', 'tidak-ada-nama-ini')
        ->assertSeeIn('@user-empty', 'Tidak ada pengguna yang cocok. Periksa kata kunci atau pilih Semua role.')
        ->assertSeeIn(UAM_RANGE, '0 dari 0')
        ->assertPresent('[data-test="user-table"] tbody tr [data-test="user-empty"]')
        ->assertNoJavaScriptErrors();
});

it('ACCESS-08, D-213 g, D-214 a, D-287, D-288, D-291: filter role langsung mengubah URL dan daftar, ikut membawa kata kunci; "Semua role" menghapusnya', function () {
    uamSuperadmin();
    $assistant = uamUser('Citra Asisten', 'assistant', '628136666002');
    $doctor = uamUser('Dedi Dokter', 'doctor', '628137777003');
    $patient = uamUser('Eka Pasien', 'patient', '628138888004');

    $page = uamPage();
    uamPickRole($page, 'Asisten')
        ->assertQueryStringHas('role', 'assistant')
        ->assertSeeIn('#user-role-filter', 'Role: Asisten')
        ->assertPresent("@user-{$assistant->id}")
        ->assertMissing("@user-{$doctor->id}")
        ->assertMissing("@user-{$patient->id}")
        ->assertSeeIn(UAM_RANGE, '1–1 dari 1');

    $page->fill('#user-search', 'zzz')
        ->assertQueryStringHas('role', 'assistant')
        ->assertQueryStringHas('q', 'zzz')
        ->assertSeeIn('@user-empty', 'Tidak ada pengguna yang cocok.');

    // D-287: kata kosong dikirim otomatis sehingga `q` dibuang.
    $page->fill('#user-search', '')->assertQueryStringMissing('q');
    uamPickRole($page, 'Semua role')
        ->assertQueryStringMissing('role')
        ->assertPresent("@user-{$doctor->id}");
});

it('ACCESS-08, D-213 g, D-214 a, D-286, D-294: paginasi bawaan 10 per halaman dengan rentang di baris bawah, tombol paginasi, dan page di URL', function () {
    uamSuperadmin();
    User::factory()->count(25)->create();

    $page = uamPage();
    expect(uamRowNames($page))->toHaveCount(10);
    $page->assertSeeIn(UAM_RANGE, '1–10 dari 26')
        ->assertAttribute(UAM_PAGINATION.' nav', 'aria-label', 'Halaman daftar pengguna')
        ->assertAttribute(UAM_PAGINATION.' button[aria-label="Ke halaman sebelumnya"]', 'disabled', '');

    $page->click(UAM_PAGINATION.' button[aria-label="Ke halaman berikutnya"]')->assertQueryStringHas('page', '2')
        ->assertSeeIn(UAM_RANGE, '11–20 dari 26');
    expect(uamRowNames($page))->toHaveCount(10);

    $page->click(UAM_PAGINATION.' button[aria-label="Ke halaman terakhir"]')->assertQueryStringHas('page', '3')
        ->assertSeeIn(UAM_RANGE, '21–26 dari 26')
        ->assertAttribute(UAM_PAGINATION.' button[aria-label="Ke halaman berikutnya"]', 'disabled', '');
    expect(uamRowNames($page))->toHaveCount(6);

    $page->click(UAM_PAGINATION.' button[aria-label="Ke halaman pertama"]')->assertSeeIn(UAM_RANGE, '1–10 dari 26');
    expect(uamRowNames(visit('/admin/users?role=superadmin')->resize(1440, 900)->refresh()))->toHaveCount(1);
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

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §2, design/06-accessibility.md §Fokus keyboard: sheet Admin + cabang dan chip cabang tanpa scroll horizontal di 390/768/1440, kotak cabang bertarget sentuh, fokus keyboard bercincin', function () {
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
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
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

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, D-114: menu, sheet, dan dialog bisa dikerjakan dengan keyboard; fokus kembali ke menu baris dengan cincin fokus', function () {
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

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/04-components/05-overlays-feedback.md §1 dan §2, D-286, D-294: tanpa scroll horizontal, satu h1, kontrol cari/filter/paginasi/menu bertarget sentuh, sheet dan dialog muat layar di 390/768/1440', function () {
    uamSuperadmin();
    $long = uamUser('Nama Pengguna Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris Daftar Pengguna', ['doctor', 'assistant'], '628136666002'); // D-244: Admin diuji di tes sheet Admin + cabang (kotak izin disembunyikan untuk Admin)
    User::factory()->count(22)->create();

    // D-286: bawaan 10 per halaman; `per_page=50` (pilihan resmi) menjaga baris nama panjang tetap di halaman yang dibuka.
    $page = visit('/admin/users?per_page=50');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $touch = $width < 768 ? 44 : 40;

        expect($page->script(uamHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector("#user-search").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($touch, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector("#user-role-filter").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($touch, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="user-pagination"] button[aria-label="Ke halaman berikutnya"]\').getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}") // D-304, D-297: tombol paginasi 44px ponsel / 32px mulai 768px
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
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

        // offsetHeight: dialog masuk dengan zoom-in-95, getBoundingClientRect mengecil selama animasi.
        $page->click("@user-{$long->id}-menu")->click('Nonaktifkan')->assertPresent('[role="dialog"]');
        expect($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width} dialog")
            ->and($page->script('() => document.querySelector(\'[data-test="confirm-status-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($touch, "lebar {$width} dialog");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});
