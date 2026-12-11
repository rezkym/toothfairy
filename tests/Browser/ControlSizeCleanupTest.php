<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;

/**
 * MT-T11.10-05 (D-251 butir 7, D-238 butir 3, D-245; DESIGN.md aturan 10): sesudah `CONTROL_SIZE` yang berlebihan dihapus,
 * kolom isian dan tombol ukuran bawaan (`ui/input`, `ui/button`) di halaman utama tetap 44px di 390px dan 40px di ≥768px,
 * tanpa scroll horizontal. Masuk/Daftar dan filter admin/users sudah dibuktikan `TouchTargetSizeTest`.
 */
/**
 * D-271 (5): satu-satunya pengecualian — tautan nama baris tabel (nama pasien di Pasien, nama di Persetujuan) tetap 24px di
 * ≥768px (WCAG 2.2 AA 2.5.8); di ponsel area kliknya ≥44px dan ikut diukur. Tombol urut judul kolom dan tombol aksi baris
 * ukuran `sm` (`h-8`) tetap dikecualikan aturan lama (design/04-components/01-buttons-forms.md §1).
 */
const ROW_NAME_LINK_SELECTOR = '[data-test^="patient-name-link-"], [data-test^="view-approval-"]';

/**
 * Input, pilihan "Urutkan menurut", area sentuh kotak pilih (label induk), dan tombol bawaan. Termasuk kontrol bar atas yang
 * ditambah D-291/D-292 (filter berlabel di pemicu dan pemilih "Baris per halaman" di baris atas tabel (D-331; sebelumnya baris bawah) = `select-trigger`, tombol
 * pemilih tanggal = `button`). Tombol paginasi `« ‹ › »` (D-304) dikecualikan dari harapan 40px seperti tombol aksi baris (D-297):
 * 44px di ponsel dan 32px mulai 768px (`size-11 md:size-8`), diukur terpisah di `pageButtons`.
 */
const CONTROL_HEIGHTS = <<<'JS'
() => {
    const visible = (e) => e.offsetParent !== null && e.getBoundingClientRect().width > 0;
    const exempt = window.innerWidth >= 768 ? '__ROW_NAME_LINK__' : null;
    const fields = [...document.querySelectorAll('[data-slot="input"], [data-slot="select-trigger"]')].filter(visible);
    const checkboxAreas = [...document.querySelectorAll('table [data-slot="checkbox"]')].map((e) => e.closest('label')).filter(visible);
    const buttons = [...document.querySelectorAll('[data-slot="button"]')].filter(visible)
        .filter((e) => !/(^|\s)(h-8|size-\d+)(\s|$)/.test(e.className) && !e.className.includes('h-8'))
        .filter((e) => exempt === null || !e.matches(exempt));
    const pageButtons = [...document.querySelectorAll('[data-slot="pagination"] button')].filter(visible);
    return { inputs: [...fields, ...checkboxAreas].map((e) => e.offsetHeight), buttons: buttons.map((e) => e.offsetHeight), pageButtons: pageButtons.map((e) => e.offsetHeight) };
}
JS;

function assertControlHeights(mixed $page, int $width, string $label): void
{
    $expected = $width < 768 ? 44 : 40;
    $heights = $page->script(str_replace('__ROW_NAME_LINK__', ROW_NAME_LINK_SELECTOR, CONTROL_HEIGHTS));

    expect(count($heights['inputs']) + count($heights['buttons']))->toBeGreaterThan(0, "{$label} {$width}");
    foreach (array_merge($heights['inputs'], $heights['buttons']) as $height) {
        expect($height)->toBe($expected, "{$label} lebar {$width}");
    }
    // D-304: tombol paginasi 44px di ponsel, 32px mulai 768px (bukan 40px).
    foreach ($heights['pageButtons'] as $height) {
        expect($height)->toBe($width < 768 ? 44 : 32, "{$label} tombol paginasi lebar {$width}");
    }
    expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("{$label} lebar {$width}");
}

/**
 * Dokter berpraktik di satu cabang, login sebagai dokter itu. Sejak D-266 dokter tidak membuka walk-in, jadi `$asAssistant`
 * login sebagai asisten dokter yang sama.
 */
function controlSizeStaff(bool $asAssistant = false): User
{
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    $staff = $asAssistant ? User::factory()->assistantOf($doctor->doctor, $branch)->withCurrentConsent()->create() : $doctor;
    test()->actingAs($staff);

    return $staff;
}

/** Dua pendaftaran menunggu persetujuan di praktik petugas: baris sungguhan di tabel Pasien dan Persetujuan (D-271 (5)). */
function controlSizeRows(): void
{
    $practice = DoctorBranch::query()->sole();
    $session = AppointmentSession::factory()->create(['doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id]);

    foreach (['Siti Aminah', 'Budi Santoso'] as $name) {
        Appointment::factory()->create(['patient_id' => Patient::factory()->create(['name' => $name])->id, 'appointment_session_id' => $session->id]);
    }
}

/**
 * Sheet sudah diam: `[role="dialog"]` ada dan animasi bukanya (beserta turunannya) tidak berjalan lagi (06-testing-pola-browser.md §Penantian: tanpa jeda tetap [D-111]),
 * pengganti jeda tetap `wait(0.5)`. Berkas ini mandiri (file test lain tidak dimuat pada proses paralel).
 */
const CONTROL_SIZE_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

// Pola K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar [D-111]): satu `visit` per halaman, tiap lebar `resize` + `refresh`.
it('D-251 butir 7, D-265, D-266, D-291, D-292, D-294: halaman petugas (pasien, walk-in oleh asisten, persetujuan; dengan baris data) — Input, Urutkan menurut, kotak pilih, dan Button bawaan 44/40', function (string $path, string $name, bool $asAssistant) {
    controlSizeStaff($asAssistant);
    controlSizeRows();

    $page = visit($path);
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        assertControlHeights($page, $width, $path);
    }
})->with([['/staff/patients', 'pasien', false], ['/staff/walk-in/create', 'walkin', true], ['/staff/approvals', 'persetujuan', false]]);

it('D-251 butir 7: booking pasien — Input dan Button bawaan 44/40', function () {
    $this->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create());

    $page = visit('/booking');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        assertControlHeights($page, $width, 'booking');
    }
});

it('D-251 butir 7, D-291, D-292, D-294: admin/users, form sheet "Tambah pengguna", dan Audit log — Input dan Button bawaan 44/40', function () {
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin);
    activity('auth')->causedBy($superadmin)->withProperties(['result' => 'success'])->log('login');

    $page = null;
    foreach ([390, 768, 1440] as $width) {
        // `navigate` memuat ulang di lebar baru: sheet dan fokus dari putaran sebelumnya tidak terbawa.
        $page = ($page === null ? visit('/admin/users')->resize($width, 900)->refresh() : $page->resize($width, 900)->navigate('/admin/users'))->assertNoJavaScriptErrors();
        assertControlHeights($page, $width, 'admin/users');

        $page->click('@add-user-button')->assertPresent('[role="dialog"]')->assertScript(CONTROL_SIZE_SHEET_SETTLED);
        assertControlHeights($page, $width, 'form sheet');
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

        $audit = $page->navigate('/admin/audit-log')->assertNoJavaScriptErrors()->assertPresent('[data-test="audit-log-table"] tbody tr');
        assertControlHeights($audit, $width, 'audit log');
    }
});
