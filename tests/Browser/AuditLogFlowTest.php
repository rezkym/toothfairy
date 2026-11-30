<?php

use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/**
 * OPS-05, NFR-15, PRD §11.4/§12.5; halaman `admin/audit-log` (design/06 §5), kontrak D-218 (03-system-design §2.2; keputusan
 * USER K1–K6: nilai klinis tidak pernah tampil, teks alasan tampil, identitas pasien dan nama berkas disembunyikan), keputusan
 * D-219 (tampilan, jawaban orchestrator), tabel/daftar design/04 §7.1 + design/03 §6, sheet design/04 §8.2, fokus D-114, nav
 * design/03 §2.1. Hanya yang tak bisa dibuktikan Feature/Vitest (08 §3 D-111): alur ujung-ke-ujung, ukuran/posisi terhitung,
 * keyboard, bahwa nilai rahasia fixture tidak ada di DOM (termasuk atribut `data-page` Inertia).
 */
const ALF_SIDEBAR = '[data-sidebar="sidebar"]';
const ALF_NAV = '[data-sidebar="sidebar"] [data-test="nav-admin-audit-log"]';
const ALF_ACTIVE_NAV = '[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]';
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

// D-291, D-294: rentang "1–10 dari N" di bar info atas tabel, tombol paginasi bernomor di `audit-log-pagination`.
const ALF_RANGE = '[data-test="audit-log-table-info"] [data-slot="pagination-range"]';
const ALF_PAGINATION = '[data-test="audit-log-pagination"]';
const ALF_DATE_POPOVER = '[data-test="audit-log-filter-date-popover"]';

/** D-292: klik satu tanggal di kalender popover rentang (`td[data-day]` = Y-m-d). */
function alfPickDay(mixed $page, string $date): mixed
{
    return $page->click(ALF_DATE_POPOVER." td[data-day=\"{$date}\"] button");
}

function alfHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/** Jeda 0,3 dtk agar Select siap dibuka setelah kunjungan Inertia (pola StaffReportsIndexTest, UserAccessManagementFlowTest). */
function alfPickLogName(mixed $page, string $label): mixed
{
    return $page->wait(0.3)->click('#audit-log-name')->click('[role="option"]:has-text("'.$label.'")');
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

it('OPS-05, design/06 §5, D-219 a, D-288: h1, judul, tanpa tombol utama, rentang bar info, kolom, dan isi baris (zona klinik, tamu, objek)', function () {
    $logs = alfFixtures();

    alfPage()
        ->assertTitleContains('Audit log')
        ->assertScript('document.querySelector("main h1").textContent', 'Audit log')
        ->assertCount('main button[data-slot="button"][class*="bg-primary"]', 0)
        // D-288: teks "9 catatan" dihapus; jumlah tetap terbaca di rentang bar info.
        ->assertSeeIn(ALF_RANGE, '1–9 dari 9')
        ->assertScript('() => ["Waktu", "Pengguna", "Aksi", "Objek"].every((title) => document.querySelector(\'[data-test="audit-log-table"] thead\').textContent.includes(title))', true)
        ->assertSeeIn("@audit-log-{$logs['consent']->id}-time", '14 Nov 2026, 08.00')
        ->assertSeeIn("@audit-log-{$logs['consent']->id}-causer", 'Rina Superadmin')
        ->assertSeeIn("@audit-log-{$logs['consent']->id}-action", 'Aktifkan teks persetujuan')
        ->assertSeeIn("[data-test=\"audit-log-{$logs['consent']->id}-action\"] p:last-child", 'Teks persetujuan')
        ->assertSeeIn("@audit-log-{$logs['consent']->id}-subject", 'Teks persetujuan #7')
        ->assertSeeIn("@audit-log-{$logs['guest']->id}-causer", 'Tanpa pengguna (tamu)')
        ->assertSeeIn("@audit-log-{$logs['guest']->id}-subject", '—')
        ->assertSeeIn("@audit-log-{$logs['guest']->id}-time", '12 Nov 2026, 10.00')
        ->assertDontSee('Tidak ada catatan yang cocok.')
        ->assertDontSee('Belum ada catatan audit.');

    // Terbaru di atas (created_at lalu id) dan hanya tombol "Detail" per baris (selain kotak pilih baris D-265): tanpa tombol ubah/hapus.
    $page = alfPage();
    expect(alfRowIds($page))->toBe(array_map(fn (Activity $log) => $log->id, [
        $logs['file'], $logs['move'], $logs['identity'], $logs['medical'], $logs['cancel'], $logs['tooth'], $logs['consent'], $logs['login'], $logs['guest'],
    ]))->and($page->script('() => [...new Set([...document.querySelectorAll(\'[data-test="audit-log-table"] tbody button\')].map((b) => b.textContent.trim()))]'))->toBe(['Detail']);
});

it('OPS-05, D-219 a, D-287, D-291, D-292: bar atas — kolom cari "Pengguna" (label sr-only, tanpa tombol Cari), "Jenis log: Semua", tombol "Tanggal: Semua tanggal"; tanpa "Hapus filter"', function () {
    alfFixtures();

    alfPage()
        ->assertScript('document.querySelector(\'label[for="audit-log-causer"]\').textContent', 'Pengguna')
        ->assertScript('document.querySelector(\'label[for="audit-log-causer"]\').classList.contains("sr-only")', true)
        ->assertAttribute('#audit-log-causer', 'placeholder', 'Nama pengguna')
        ->assertAttribute('#audit-log-causer', 'type', 'search')
        ->assertCount('[data-test="audit-log-filters"] form[role="search"] button', 0)
        ->assertSeeIn('#audit-log-name', 'Jenis log: Semua')
        ->assertAttribute('#audit-log-name', 'aria-label', 'Jenis log')
        ->assertSeeIn('#audit-log-date', 'Tanggal: Semua tanggal')
        ->assertDontSee('Tanggal mulai')
        ->assertDontSee('Tanggal akhir')
        ->assertDontSee('Hapus filter');
});

it('OPS-05, D-218, D-219 a, D-288, D-291: filter jenis log langsung mengubah URL dan daftar; "Semua jenis log" menghapusnya', function () {
    $logs = alfFixtures();

    $page = alfPage();
    alfPickLogName($page, 'Akun & login')
        ->assertQueryStringHas('log_name', 'auth')
        ->assertSeeIn('#audit-log-name', 'Jenis log: Akun & login')
        ->assertSeeIn(ALF_RANGE, '1–2 dari 2')
        ->assertPresent("@audit-log-{$logs['login']->id}")
        ->assertPresent("@audit-log-{$logs['guest']->id}")
        ->assertMissing("@audit-log-{$logs['consent']->id}");
    expect(alfRowIds($page))->toBe([$logs['login']->id, $logs['guest']->id]);

    alfPickLogName($page, 'Semua jenis log')
        ->assertQueryStringMissing('log_name')
        ->assertSeeIn('#audit-log-name', 'Jenis log: Semua')
        ->assertSeeIn(ALF_RANGE, '1–9 dari 9');
});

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

it('OPS-05, D-218, D-219 a, D-292: rentang tanggal lewat kalender popover — tanggal pertama memberi bantuan tanpa mengirim, dua tanggal (dibalik otomatis) menerapkan rentang, tanggal sama dua kali = satu hari, "Hapus tanggal" menghapus; galat server di bawah tombol', function () {
    $logs = alfFixtures();

    // Kalender dibuka pada bulan rentang yang berlaku: halaman dibuka dengan rentang 14 Nov (tujuh log 14 Nov WIB).
    $page = alfPage(query: '?date_from=2026-11-14&date_to=2026-11-14')
        ->assertSeeIn('#audit-log-date', 'Tanggal: 14 Nov 2026')
        ->assertSeeIn(ALF_RANGE, '1–7 dari 7');

    // Tanggal pertama saja: kalimat bantuan, belum ada kiriman.
    alfPickDay($page->click('#audit-log-date'), '2026-11-13')
        ->assertSeeIn(ALF_DATE_POPOVER, 'Pilih tanggal akhir, atau klik tanggal yang sama untuk satu hari.')
        ->assertQueryStringHas('date_from', '2026-11-14')
        ->assertSeeIn(ALF_RANGE, '1–7 dari 7');

    // Tanggal kedua lebih awal: urutan dibalik otomatis, rentang 12–13 Nov langsung berlaku dan popover menutup.
    alfPickDay($page, '2026-11-12')
        ->assertQueryStringHas('date_from', '2026-11-12')
        ->assertQueryStringHas('date_to', '2026-11-13')
        ->assertMissing(ALF_DATE_POPOVER)
        ->assertSeeIn('#audit-log-date', 'Tanggal: 12 Nov – 13 Nov 2026')
        ->assertSeeIn(ALF_RANGE, '1–2 dari 2');
    expect(alfRowIds($page))->toBe([$logs['login']->id, $logs['guest']->id]);

    // Hari kalender zona klinik: 13 Nov saja (klik tanggal yang sama dua kali) = hanya login 13 Nov 12.00 WIB.
    alfPickDay(alfPickDay($page->click('#audit-log-date'), '2026-11-13'), '2026-11-13')
        ->assertQueryStringHas('date_from', '2026-11-13')
        ->assertQueryStringHas('date_to', '2026-11-13')
        ->assertSeeIn('#audit-log-date', 'Tanggal: 13 Nov 2026')
        ->assertSeeIn(ALF_RANGE, '1–1 dari 1');

    // "Hapus tanggal" menghapus rentang.
    $page->click('#audit-log-date')->click(ALF_DATE_POPOVER.' button:has-text("Hapus tanggal")')
        ->assertQueryStringMissing('date_from')
        ->assertQueryStringMissing('date_to')
        ->assertSeeIn('#audit-log-date', 'Tanggal: Semua tanggal')
        ->assertSeeIn(ALF_RANGE, '1–9 dari 9');

    // Tanggal akhir sebelum mulai (hanya lewat URL; kalender membalik urutan): galat 422 server di bawah tombol rentang.
    $page->navigate('/admin/audit-log?date_from=2026-11-13&date_to=2026-11-12')
        ->assertSeeIn('#audit-log-date-error', 'Tanggal akhir harus berupa tanggal setelah atau sama dengan')
        ->assertAttribute('#audit-log-date', 'aria-invalid', 'true')
        ->assertAttribute('#audit-log-date', 'aria-describedby', 'audit-log-date-error');
});

it('OPS-05, D-218, D-219 a, D-286, D-294: paginasi bawaan 10 per halaman dengan rentang di bar info, tombol bernomor, dan filter ikut terbawa', function () {
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    test()->actingAs($admin);

    foreach (range(1, 25) as $number) {
        alfRow('schedules', 'update_session', ['doctor_id' => $number], $admin, 'App\Models\AppointmentSession', $number, sprintf('2026-11-01 %02d:00:00', $number % 24));
    }
    alfRow('auth', 'login', ['result' => 'success'], null, null, null, '2026-10-01 00:00:00');

    $page = alfPage();
    $page->assertSeeIn(ALF_RANGE, '1–10 dari 26')
        ->assertAttribute(ALF_PAGINATION.' button[aria-label="Ke halaman sebelumnya"]', 'disabled', '')
        ->click(ALF_PAGINATION.' button[aria-label="Ke halaman berikutnya"]')
        ->assertQueryStringHas('page', '2')
        ->assertSeeIn(ALF_RANGE, '11–20 dari 26')
        ->click(ALF_PAGINATION.' button[aria-label="Ke halaman terakhir"]')
        ->assertQueryStringHas('page', '3')
        ->assertSeeIn(ALF_RANGE, '21–26 dari 26')
        ->assertAttribute(ALF_PAGINATION.' button[aria-label="Ke halaman berikutnya"]', 'disabled', '');
    expect(alfRowIds($page))->toHaveCount(6);

    $page->click(ALF_PAGINATION.' button[aria-label="Ke halaman pertama"]')->assertSeeIn(ALF_RANGE, '1–10 dari 26');
    expect(alfRowIds($page))->toHaveCount(10);

    alfPickLogName($page, 'Jadwal & sesi')
        ->assertQueryStringHas('log_name', 'schedules')
        ->assertSeeIn(ALF_RANGE, '1–10 dari 25')
        ->click(ALF_PAGINATION.' button[aria-label="Ke halaman berikutnya"]')
        ->assertQueryStringHas('log_name', 'schedules')
        ->assertQueryStringHas('page', '2')
        ->assertSeeIn(ALF_RANGE, '11–20 dari 25');
});

it('OPS-05, D-219 b: sheet log non-klinis memuat waktu zona, pengguna, objek, Keterangan, serta Sebelum dan Sesudah berlabel', function () {
    $logs = alfFixtures();

    $page = alfPage();
    alfOpenSheet($page, $logs['tooth'])
        ->assertSeeIn('@audit-log-sheet', 'Ubah kondisi gigi')
        ->assertSeeIn('[data-test="audit-log-sheet"] [data-slot="sheet-description"]', 'Kondisi gigi')
        ->assertSeeIn('@audit-log-sheet', '14 Nov 2026, 09.00 WIB')
        ->assertSeeIn('@audit-log-sheet', 'Rina Superadmin')
        ->assertSeeIn('@audit-log-sheet', 'Kondisi gigi #5')
        ->assertSeeIn('@audit-log-info', 'Keterangan')
        ->assertSeeIn('@audit-log-info', 'Kode')
        ->assertSeeIn('@audit-log-info', 'C01')
        ->assertSeeIn('@audit-log-before', 'Sebelum')
        ->assertSeeIn('@audit-log-before', 'Karies')
        ->assertSeeIn('@audit-log-before', 'Aktif')
        ->assertSeeIn('@audit-log-before', 'Ya')
        ->assertSeeIn('@audit-log-before', 'Simbol')
        ->assertSeeIn('@audit-log-before', '—')
        ->assertSeeIn('@audit-log-after', 'Sesudah')
        ->assertSeeIn('@audit-log-after', 'Karies dalam')
        ->assertSeeIn('@audit-log-after', 'Tidak')
        ->assertMissing('@audit-log-restricted-note')
        // Kunci rahasia (`password`) disaring server: tidak tampil walau ada di log.
        ->assertDontSee('PASSWORD-RAHASIA')
        // Read-only: tanpa tombol selain Tutup, dan tanpa isian.
        ->assertScript('[...document.querySelectorAll(\'[data-test="audit-log-sheet"] button\')].map((b) => b.textContent.trim()).join(",")', 'Tutup')
        ->assertScript('document.querySelectorAll(\'[data-test="audit-log-sheet"] input, [data-test="audit-log-sheet"] textarea\').length', 0);
    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

    // Log tanpa pelaku: "Tanpa pengguna (tamu)" dan tanpa objek "—"; info berisi hasil gagal apa adanya.
    alfOpenSheet($page, $logs['guest'])
        ->assertSeeIn('@audit-log-sheet', 'Tanpa pengguna (tamu)')
        ->assertSeeIn('@audit-log-info', 'failed')
        ->assertSeeIn('@audit-log-info', 'phone_password');
});

it('OPS-05, D-218 K2/K3, D-219 b: teks alasan tampil di sheet (pembatalan dan pindah akun)', function () {
    $logs = alfFixtures();

    $page = alfPage();
    alfOpenSheet($page, $logs['cancel'])
        ->assertSeeIn('@audit-log-sheet', 'Batalkan pendaftaran')
        ->assertSeeIn('@audit-log-info', 'Alasan pembatalan')
        ->assertSeeIn('@audit-log-info', 'Pasien sakit demam tinggi')
        ->assertSeeIn('@audit-log-before', 'registered')
        ->assertSeeIn('@audit-log-after', 'cancelled');
    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

    alfOpenSheet($page, $logs['move'])
        ->assertSeeIn('@audit-log-info', 'Alasan')
        ->assertSeeIn('@audit-log-info', 'Pindah ke akun suami');
});

it('NFR-15, D-218 K1/K6, D-219 b: log medical-records menampilkan catatan dan nama field berubah, tanpa nilai klinis di DOM', function () {
    $logs = alfFixtures();

    $page = alfPage();
    alfOpenSheet($page, $logs['medical'])
        ->assertSeeIn('@audit-log-sheet', 'Ubah catatan medis')
        ->assertSeeIn('@audit-log-sheet', 'Drg. Klinis')
        ->assertSeeIn('@audit-log-restricted-note', 'Isi klinis tetap butuh izin eksplisit.')
        ->assertSeeIn('@audit-log-changed-fields', 'Bagian yang berubah')
        ->assertSeeIn('@audit-log-changed-fields', 'diagnosis')
        ->assertSeeIn('@audit-log-changed-fields', 'summary')
        ->assertSeeIn('@audit-log-info', 'Versi')
        ->assertMissing('@audit-log-before')
        ->assertMissing('@audit-log-after')
        ->assertDontSee('DIAGNOSIS-RAHASIA-LAMA')
        ->assertDontSee('DIAGNOSIS-RAHASIA-BARU')
        ->assertDontSee('RINGKASAN-RAHASIA');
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
            expect($html)->not->toContain($secret, "query {$query}");
        }
    }
});

it('08-testing §5A, design/07 §5, D-114, D-219 b: tombol Detail, sheet, dan penutupan bisa dengan keyboard; fokus kembali ke tombol dengan cincin fokus', function () {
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

it('NFR-01, design/03 §6, design/04 §1/§7.1/§8.2, D-219 a: tanpa scroll horizontal, satu h1, target sentuh, daftar di ponsel, sheet muat layar di 390/768/1440', function () {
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
            // Teks isian wajib 16px di ponsel (design/04 §2.1, DL-52); tablet/desktop memakai ukuran bawaan kit.
            ->and($page->script('() => getComputedStyle(document.querySelector("#audit-log-causer")).fontSize'))->toBe($width < 768 ? '16px' : '14px', "lebar {$width}")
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

        $page->screenshot(filename: "mt-t8-4-01b-sheet-{$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});

it('OPS-05, design/03 §2.1, D-219, D-262: grup Administrasi memuat Audit log sebagai item tingkat atas terakhir (sesudah Pengaturan sistem beserta anaknya), aktif di halamannya', function () {
    alfFixtures();

    alfPage()
        ->assertSeeIn(ALF_SIDEBAR, 'Administrasi')
        ->assertSeeIn(ALF_NAV, 'Audit log')
        ->assertCount(ALF_NAV, 1)
        ->assertAttribute(ALF_NAV, 'href', '/admin/audit-log')
        ->assertAttribute(ALF_ACTIVE_NAV, 'data-test', 'nav-admin-audit-log');

    // D-262 [lama: urutan datar ..., nav-admin-audit-log, nav-admin-whatsapp — diubah atas izin D-254 c]: Dokter anak Cabang;
    // Kondisi gigi, Teks persetujuan, WhatsApp anak Pengaturan sistem; Audit log item tingkat atas terakhir. Induk yang tertutup dibuka dulu.
    $adminPage = visit('/admin/audit-log')->resize(1440, 900)->refresh();
    $adminPage->script('() => document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test$="-toggle"][aria-expanded="false"]\').forEach((button) => button.click())');
    $order = $adminPage->script('() => [...document.querySelectorAll(\'[data-sidebar="sidebar"] [data-test^="nav-admin-"]\')].map((el) => el.dataset.test).filter((id) => !id.endsWith("-toggle"))');
    expect($order)->toBe(['nav-admin-users', 'nav-admin-branches', 'nav-admin-doctors', 'nav-admin-settings', 'nav-admin-tooth-conditions', 'nav-admin-consent-texts', 'nav-admin-whatsapp', 'nav-admin-audit-log']);
});

it('OPS-05: menu Audit log di sidebar membuka daftar log', function () {
    alfFixtures();

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click(ALF_NAV)
        ->assertPathIs('/admin/audit-log')
        ->assertNoJavaScriptErrors();
});

it('ACCESS-09, D-219: menu Audit log tampil hanya bila izin audit-log.view dimiliki', function (string $role, bool $explicitPermission, bool $visible) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);

    if ($explicitPermission) {
        $user->givePermissionTo('audit-log.view');
    }

    $this->actingAs($user);
    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    if ($visible) {
        // D-262 [lama: assertSeeIn judul "Administrasi" — dihapus atas izin D-254 c]: grup berisi satu item tanpa judul.
        $page->assertSeeIn(ALF_NAV, 'Audit log');
    } else {
        $page->assertMissing(ALF_NAV);
    }
})->with([
    'pasien' => ['patient', false, false],
    // D-250: dokter dan asisten memegang audit-log.view lewat role, jadi menu tampil (halaman dan kalimat lingkup: MT-T11.8-02).
    'dokter' => ['doctor', false, true],
    'asisten' => ['assistant', false, true],
    'admin tanpa izin' => ['admin', false, false],
    // D-244 (3): Admin tanpa cabang ditolak gerbang, izin props kosong → menu tidak tampil walau diberi izin eksplisit.
    'admin berizin eksplisit' => ['admin', true, false],
]);
