<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/**
 * OPS-05, NFR-15, domains/10-reports-audit/ui.md §1, 04-security-privacy.md §Audit; halaman `admin/audit-log` (domains/10-reports-audit/ui.md §2.2), kontrak D-218 (domains/10-reports-audit/backend.md §1 dan §5; keputusan
 * USER K1–K6: nilai klinis tidak pernah tampil, teks alasan tampil, identitas pasien dan nama berkas disembunyikan), keputusan
 * D-219 (tampilan, jawaban orchestrator), tabel/daftar design/04-components/03-tables-lists.md §Tabel dan bingkai gulir + design/03-layout-navigation.md §6, sheet design/04-components/05-overlays-feedback.md §2, fokus D-114, nav
 * design/03-layout-navigation-sidebar.md §2.1. Hanya yang tak bisa dibuktikan Feature/Vitest (06-testing-pola-browser.md §Kapan Browser dipakai, D-111): alur ujung-ke-ujung, ukuran/posisi terhitung,
 * keyboard, bahwa nilai rahasia fixture tidak ada di DOM (termasuk atribut `data-page` Inertia).
 * [D-402] Isi halaman (judul, h1, kolom, baris, filter, kalender rentang, paginasi), isi sheet per jenis log, dan menu per peran
 * dipindah ke Vitest (`pages/admin/audit-log`, `audit-log-table`, `audit-log-filters`, `audit-log-detail`, `date-range-filter`,
 * `app-sidebar*`) dan Feature (`AuditLogTest`, `AuditLogSortTest`).
 */
const ALF_SECRETS = [
    'DIAGNOSIS-RAHASIA-LAMA', 'DIAGNOSIS-RAHASIA-BARU', 'RINGKASAN-RAHASIA', 'NIK-LAMA-RAHASIA', 'NIK-BARU-RAHASIA',
    'ALAMAT-LAMA-RAHASIA', 'ALAMAT-BARU-RAHASIA', 'FOTO-RONTGEN-RAHASIA', 'PASSWORD-RAHASIA', 'OTP-RAHASIA',
];

/** @param array<string, mixed> $properties */
function alfRow(string $logName, string $description, array $properties, ?User $causer, ?string $subjectType, ?int $subjectId, string $at): Activity
{
    return Activity::query()->create([
        'log_name' => $logName, 'description' => $description, 'properties' => $properties,
        'causer_type' => $causer?->getMorphClass(), 'causer_id' => $causer?->id,
        'subject_type' => $subjectType, 'subject_id' => $subjectId,
        'created_at' => $at, 'updated_at' => $at,
    ]);
}

/**
 * Sembilan log (waktu UTC → zona klinik WIB +7). Superadmin sudah menyetujui teks aktif dan login.
 *
 * @return array<string, Activity>
 */
function alfFixtures(): array
{
    $admin = User::factory()->withCurrentConsent()->create(['name' => 'Rina Superadmin'])->assignRole('superadmin');
    $doctor = User::factory()->create(['name' => 'Dokter Penguji']);
    $clinical = User::factory()->create(['name' => 'Drg. Klinis']);
    test()->actingAs($admin);

    return [
        'consent' => alfRow('consents', 'publish_consent_text', ['consent_type' => 'privacy_notice', 'version' => 3, 'previous_version' => null], $admin, 'App\Models\ConsentText', 7, '2026-11-14 01:00:00'),
        'tooth' => alfRow('tooth-conditions', 'update_tooth_condition', [
            'code' => 'C01', 'password' => 'PASSWORD-RAHASIA',
            'before' => ['label' => 'Karies', 'symbol' => null, 'color' => '#FF0000', 'is_active' => true],
            'after' => ['label' => 'Karies dalam', 'symbol' => 'K', 'color' => '#CC0000', 'is_active' => false],
        ], $admin, 'App\Models\ToothCondition', 5, '2026-11-14 02:00:00'),
        'cancel' => alfRow('appointments', 'cancel_appointment', [
            'source' => 'online', 'appointment_session_id' => 9, 'method' => 'patient',
            'cancellation_reason' => 'Pasien sakit demam tinggi', 'before' => ['status' => 'registered'], 'after' => ['status' => 'cancelled'],
        ], $admin, 'App\Models\Appointment', 12, '2026-11-14 02:30:00'),
        'medical' => alfRow('medical-records', 'save_medical_record', [
            'version' => 5, 'method' => 'direct',
            'old' => ['diagnosis' => 'DIAGNOSIS-RAHASIA-LAMA'],
            'new' => ['diagnosis' => 'DIAGNOSIS-RAHASIA-BARU', 'summary' => 'RINGKASAN-RAHASIA'],
        ], $clinical, 'App\Models\MedicalRecord', 21, '2026-11-14 02:45:00'),
        'identity' => alfRow('patients', 'update_patient_identity', [
            'before' => ['nik' => 'NIK-LAMA-RAHASIA', 'address' => 'ALAMAT-LAMA-RAHASIA'],
            'after' => ['nik' => 'NIK-BARU-RAHASIA', 'address' => 'ALAMAT-BARU-RAHASIA'],
        ], $admin, 'App\Models\Patient', 4, '2026-11-14 02:50:00'),
        'move' => alfRow('patients', 'move_patient_to_account', [
            'reason' => 'Pindah ke akun suami', 'before' => ['account_user_id' => 3], 'after' => ['account_user_id' => 8],
        ], $admin, 'App\Models\Patient', 4, '2026-11-14 02:55:00'),
        'file' => alfRow('medical-files', 'upload_medical_file', [
            'name' => 'FOTO-RONTGEN-RAHASIA.jpg', 'visit_id' => 30, 'size' => 20480, 'mime_type' => 'image/jpeg',
        ], $clinical, 'Spatie\MediaLibrary\MediaCollections\Models\Media', 15, '2026-11-14 02:58:00'),
        'login' => alfRow('auth', 'login', ['user_id' => $doctor->id, 'result' => 'success', 'method' => 'phone_password', 'otp' => 'OTP-RAHASIA'], $doctor, null, null, '2026-11-13 05:00:00'),
        'guest' => alfRow('auth', 'login', ['user_id' => null, 'result' => 'failed', 'method' => 'phone_password'], null, null, null, '2026-11-12 03:00:00'),
    ];
}

function alfPage(int $width = 1440, string $query = ''): mixed
{
    return visit('/admin/audit-log'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

// D-291, D-294: rentang "1–10 dari N" di baris bawah tabel, tombol paginasi di `audit-log-pagination`.
const ALF_RANGE = '[data-test="audit-log-pagination"] [data-slot="pagination-range"]';

function alfHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/**
 * Memilih opsi filter [D-402; 06-testing-pola-browser.md §Penantian: tanpa jeda tetap: tunggu keadaan, bukan jeda]. Radix Select menulis `data-state="closed"` pada
 * pemicu sejak dipasang, jadi syarat itu sendirian sudah benar sebelum apa pun terjadi dan tidak menunggu transisi.
 * Yang ditunggu di sini: pemicu ada, tertutup, DAN daftar pilihan (`[role="listbox"]`, dirender di portal) sudah hilang
 * dari DOM, yakni animasi keluar pilihan sebelumnya selesai. `assertScript` mengulang sampai benar. Selesainya
 * kunjungan Inertia dijaga pemanggil lewat `assertQueryStringHas/Missing` sebelum pilihan berikutnya.
 */
function alfPickLogName(mixed $page, string $label): mixed
{
    return $page->assertScript('() => document.querySelector("#audit-log-name")?.getAttribute("data-state") === "closed" && document.querySelector(\'[role="listbox"]\') === null', true)
        ->click('#audit-log-name')->click('[role="option"]:has-text("'.$label.'")');
}

/** Buka sheet baris dan tunggu animasi masuk selesai (ukuran dibaca setelahnya). */
function alfOpenSheet(mixed $page, Activity $log): mixed
{
    return $page->click("@audit-log-{$log->id}-detail")->assertPresent('@audit-log-sheet')
        ->assertScript('document.querySelector(\'[data-test="audit-log-sheet"]\').getAnimations().length', 0);
}

/** Id baris pada tabel/daftar, urut tampilan. */
function alfRowIds(mixed $page): array
{
    return $page->script('() => [...document.querySelectorAll(\'[data-test="audit-log-table"] tbody tr\')].map((tr) => Number(tr.dataset.test.replace("audit-log-", "")))');
}

it('OPS-05, D-218, D-219 a, D-287, D-288: cari nama pengguna (otomatis setelah mengetik atau Enter) mengubah URL dan daftar, ikut membawa jenis log; kosong menampilkan kalimat di dalam tabel', function () {
    $logs = alfFixtures();

    $page = alfPage();
    // D-287: tanpa tombol "Cari"; kata cari terkirim otomatis setelah berhenti mengetik (assertion diulang otomatis).
    $page->fill('#audit-log-causer', 'dokter penguji')
        ->assertQueryStringHas('causer', 'dokter penguji')
        ->assertSeeIn(ALF_RANGE, '1–1 dari 1');
    expect(alfRowIds($page))->toBe([$logs['login']->id]);

    // Log tanpa pelaku tidak ikut; jenis log dibawa saat kata kunci berubah.
    alfPickLogName($page, 'Akun & login')
        ->assertQueryStringHas('log_name', 'auth')
        ->assertQueryStringHas('causer', 'dokter penguji');
    $page->fill('#audit-log-causer', 'tidak-ada-nama-ini')->keys('#audit-log-causer', ['Enter'])
        ->assertSeeIn('@audit-log-empty', 'Tidak ada catatan yang cocok. Periksa filter atau pilih Semua jenis log.')
        ->assertQueryStringHas('causer', 'tidak-ada-nama-ini')
        ->assertSeeIn(ALF_RANGE, '0 dari 0')
        ->assertScript('document.querySelectorAll(`[data-test="audit-log-table"] tbody tr`).length', 1)
        ->assertNoJavaScriptErrors();
});

it('NFR-15, D-218 K4/K5, D-219 b: identitas pasien dan nama berkas asli tidak pernah ada di DOM; hanya nama field/metadata', function () {
    $logs = alfFixtures();

    $page = alfPage();
    alfOpenSheet($page, $logs['identity'])
        ->assertSeeIn('@audit-log-sheet', 'Ubah identitas pasien')
        ->assertSeeIn('@audit-log-restricted-note', 'Isi klinis tetap butuh izin eksplisit.')
        ->assertSeeIn('@audit-log-changed-fields', 'nik')
        ->assertSeeIn('@audit-log-changed-fields', 'Alamat') // MT-T10.4-01: label properti `address` kini 'Alamat' (log branches, OQ-31); nama field klinis/identitas tetap tanpa nilai
        ->assertMissing('@audit-log-before');
    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

    alfOpenSheet($page, $logs['file'])
        ->assertSeeIn('@audit-log-sheet', 'Unggah berkas medis')
        ->assertSeeIn('@audit-log-info', 'Jenis berkas')
        ->assertSeeIn('@audit-log-info', 'image/jpeg')
        ->assertSeeIn('@audit-log-info', 'ID kunjungan');
    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

    // Seluruh dokumen (termasuk data-page Inertia) tidak memuat nilai rahasia, juga setelah halaman 2 dan filter lain.
    foreach (['', '?log_name=medical-records', '?log_name=patients', '?log_name=medical-files', '?log_name=auth'] as $query) {
        $html = alfPage(1440, $query)->script('() => document.documentElement.outerHTML');

        foreach (ALF_SECRETS as $secret) {
            // Rahasia tidak boleh muncul di halaman untuk kata cari ini.
            expect($html)->not->toContain($secret);
        }
    }
});

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, D-114, D-219 b: tombol Detail, sheet, dan penutupan bisa dengan keyboard; fokus kembali ke tombol dengan cincin fokus', function () {
    $logs = alfFixtures();
    $id = $logs['tooth']->id;

    $page = alfPage();
    $page->script("() => document.querySelector('[data-test=\"audit-log-{$id}-detail\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertAttribute("@audit-log-{$id}-detail", 'aria-label', 'Lihat detail Ubah kondisi gigi, 14 Nov 2026, 09.00')
        ->keys("@audit-log-{$id}-detail", ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertSeeIn('[role="dialog"]', 'Ubah kondisi gigi');

    for ($i = 0; $i < 6; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "audit-log-{$id}-detail");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    // Klik baris (di luar tombol) juga membuka detail baris itu; tombol "Tutup" menutupnya.
    $page->click("@audit-log-{$id}-action")->assertPresent('[role="dialog"]')
        ->assertSeeIn('[role="dialog"]', 'Ubah kondisi gigi')
        ->click('[role="dialog"] button:has-text("Tutup")')->assertMissing('[role="dialog"]');

    // Kolom cari dan filter bisa dijangkau keyboard dengan cincin fokus.
    $page->script('() => document.querySelector("#audit-log-causer").focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->fill('#audit-log-causer', 'rina')->keys('#audit-log-causer', ['Enter'])
        ->assertQueryStringHas('causer', 'rina');
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/04-components/05-overlays-feedback.md §2, D-219 a, D-300: tanpa scroll horizontal, satu h1, target sentuh, daftar di ponsel, sheet muat layar di 390/768/1440', function () {
    $logs = alfFixtures();
    $id = $logs['tooth']->id;

    $page = visit('/admin/audit-log');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';
        $touch = $width < 768 ? 44 : 40;

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Audit log')
            ->assertSeeIn("@audit-log-{$id}", 'Ubah kondisi gigi')
            ->assertSeeIn("@audit-log-{$id}", 'Rina Superadmin')
            ->assertSeeIn("@audit-log-{$id}", 'Kondisi gigi #5')
            ->assertSeeIn("@audit-log-{$id}", '14 Nov 2026, 09.00');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(alfHorizontalScroll()))->toBeFalse("lebar {$width}")
            // D-300: teks kolom cari (`SearchField`) 16px di semua lebar (design/04-components/01-buttons-forms.md §8, DL-52; dulu 14px mulai 768px).
            ->and($page->script('() => getComputedStyle(document.querySelector("#audit-log-causer")).fontSize'))->toBe('16px', "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector("#audit-log-causer").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($touch, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector("#audit-log-name").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual($touch, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"audit-log-{$id}-detail\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");

        if ($width < 768) {
            expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"audit-log-{$id}\"]').getBoundingClientRect().height"))->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        alfOpenSheet($page, $logs['tooth']);
        $sheet = $page->script('() => { const r = document.querySelector(\'[data-test="audit-log-sheet"]\').getBoundingClientRect(); return {left: Math.round(r.left), right: Math.round(r.right), width: Math.round(r.width), height: Math.round(r.height)}; }');
        expect($page->script(alfHorizontalScroll()))->toBeFalse("lebar {$width} sheet")
            ->and($sheet['right'])->toBeLessThanOrEqual($width + 1, "lebar {$width} sheet")
            ->and($sheet['width'])->toBeLessThanOrEqual($width < 768 ? $width + 1 : 441, "lebar {$width} sheet");

        if ($width < 768) {
            expect($sheet['width'])->toBeGreaterThanOrEqual($width - 1, "lebar {$width} sheet")
                ->and($sheet['height'])->toBeGreaterThanOrEqual(899, "lebar {$width} sheet");
        }
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});

/**
 * [D-402] SATU kasus lintas peran sebagai bukti ujung-ke-ujung menu Administrasi di layar (pilihan koordinator 5 Des 2026,
 * butir (b): menggantikan 33 kasus menu-per-peran di tujuh berkas Browser). Rantai per mata rantai tetap dibuktikan
 * `RoleAndPermissionSeederTest` (peran → izin), `SharedPropsTest` dan `AdminWithoutBranchGateTest` (izin → props, Admin tanpa
 * cabang mendapat izin kosong, D-244 (3)), serta `app-sidebar*.test.tsx` (izin → menu). Induk yang tertutup dibuka dulu (D-262);
 * urutan superadmin = design/03-layout-navigation-sidebar.md §2.1.
 */
it('ACCESS-08, ACCESS-09, design/03-layout-navigation-sidebar.md §2.1, D-262, D-244 (3), D-891, D-1004: menu Administrasi per peran — pasien tanpa; asisten dan dokter hanya Audit log; Admin cabang Pengguna, Cabang, Dokter, Pengaturan sistem, Bank tindakan, WhatsApp, Audit log; Admin tanpa cabang berizin eksplisit tanpa; Superadmin sembilan item berurut', function () {
    $doctor = Doctor::factory()->create();
    $branch = Branch::factory()->create();
    $unfold = '() => document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test$="-toggle"][aria-expanded="false"]\').forEach((button) => button.click())';
    $collect = '() => [...document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test^="nav-admin-"]\')].map((el) => el.dataset.test).filter((id) => !id.endsWith("-toggle"))';
    $adminWithoutBranch = User::factory()->withCurrentConsent()->create()->assignRole('admin');
    $adminWithoutBranch->givePermissionTo(['settings.manage', 'consent-texts.manage', 'whatsapp.manage']);

    $cases = [
        'pasien' => [User::factory()->withCurrentConsent()->create()->assignRole('patient'), []],
        'asisten' => [User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create()->assignRole('assistant'), ['nav-admin-audit-log']],
        'dokter' => [User::factory()->doctor()->withCurrentConsent()->create(), ['nav-admin-audit-log']],
        'admin cabang' => [User::factory()->withCurrentConsent()->adminOf($branch)->create(), ['nav-admin-users', 'nav-admin-branches', 'nav-admin-doctors', 'nav-admin-settings', 'nav-admin-treatments', 'nav-admin-whatsapp', 'nav-admin-audit-log']],
        'admin tanpa cabang berizin eksplisit' => [$adminWithoutBranch, []],
        'superadmin' => [User::factory()->withCurrentConsent()->create()->assignRole('superadmin'), ['nav-admin-users', 'nav-admin-branches', 'nav-admin-doctors', 'nav-admin-settings', 'nav-admin-tooth-conditions', 'nav-admin-treatments', 'nav-admin-consent-texts', 'nav-admin-whatsapp', 'nav-admin-audit-log']],
    ];

    foreach ($cases as $label => [$user, $expected]) {
        test()->actingAs($user);
        $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

        // Menu sudah dirender sebelum dibaca (untuk peran tanpa item Administrasi, daftar kosong sudah benar sejak awal).
        $page->assertPresent('[data-sidebar="sidebar"] [data-test^="nav-"]');
        // Membuka induk dan membaca ada di satu ekspresi yang diulang `assertScript`: React merender ulang setelah klik, jadi
        // pembacaan berikutnya melihat anak yang baru muncul. Aman diulang: hanya induk yang masih tertutup yang diklik. Label peran
        // ikut di nilai agar pesan gagal menyebut perannya.
        $page->assertScript('() => { ('.$unfold.')(); return "'.$label.': " + JSON.stringify(('.$collect.')()); }', $label.': '.json_encode($expected));
    }
});
