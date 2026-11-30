<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * BOOK-14, BOOK-16, BOOK-17; halaman `staff/approvals/index` (design/06 §4, teks & pola D-122): filter dokter/cabang/tanggal,
 * grup "Sesi hari ini/berjalan" + alert warning (design/04 §4), tabel design/04 §7.1 + daftar dua baris ponsel (design/03 §6),
 * sheet detail design/04 §8.2, dialog tolak design/04 §8.1 + design/07 §4, toast D-120, badge sidebar "Persetujuan N"
 * design/03 §2.1; kontrak D-120/D-121 (03-system-design §2.2). Waktu nyata: browser tidak memakai travelTo.
 */
const APPROVAL_SIDEBAR_NAV = '[data-sidebar="sidebar"] [data-test="nav-approvals"]';
const APPROVAL_SHEET = '[data-test="approval-sheet"]';
const REJECT_DIALOG = '[data-test="reject-dialog"]';
// D-291, D-294: rentang "1–10 dari N" di bar info atas tabel; tombol paginasi bernomor di `approval-pagination`.
const APPROVAL_RANGE = '[data-test="approval-info"] [data-slot="pagination-range"]';
const APPROVAL_PAGINATION = '[data-test="approval-pagination"]';

/** Dokter pemilik praktik di satu cabang WIB. */
function approvalDoctor(string $branchName = 'Cabang Cempaka'): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska']);
    $branch = Branch::factory()->create(['name' => $branchName, 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    return $owner;
}

/** Sesi pada praktik pertama pemilik; jam UTC (WIB = UTC+7). */
function approvalSession(User $owner, string $startsAt = '2036-11-10 01:00:00', string $endsAt = '2036-11-10 01:30:00', array $attributes = []): AppointmentSession
{
    $practice = DoctorBranch::query()->where('doctor_id', $owner->doctor->id)->firstOrFail();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $endsAt, 'capacity' => 5, ...$attributes,
    ]);
}

/** Sesi yang sedang berjalan (is_priority, boleh disetujui). */
function runningApprovalSession(User $owner): AppointmentSession
{
    $now = CarbonImmutable::now('UTC');

    return approvalSession($owner, $now->subMinutes(10)->format('Y-m-d H:i:s'), $now->addMinutes(50)->format('Y-m-d H:i:s'));
}

/** Pendaftaran PendingApproval atas nama pasien; created_at tetap agar kolom "Diajukan" pasti. */
function pendingApproval(AppointmentSession $session, string $name, string $rm, string $createdAt = '2036-11-01 02:15:00'): Appointment
{
    $appointment = Appointment::factory()->create([
        'patient_id' => Patient::factory()->create(['name' => $name, 'medical_record_number' => $rm])->id,
        'appointment_session_id' => $session->id,
    ]);
    $appointment->forceFill(['created_at' => $createdAt])->save();

    return $appointment;
}

function approvalPage(string $query = '', int $width = 1440): mixed
{
    return visit('/staff/approvals'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function approvalHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('BOOK-14, D-122, D-288, D-291, D-292: judul, h1, filter berlabel di pemicu, rentang di bar info, kolom tabel, dan isi baris', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(approvalSession($owner), 'Siti Aminah', 'RM-2036-00007');

    approvalPage()
        ->assertTitleContains('Persetujuan pendaftaran')
        ->assertScript('document.querySelector("main h1").textContent', 'Persetujuan pendaftaran')
        // D-291: label di dalam pemicu ("Dokter: Semua"), nama aksesibel = label; D-292: tanggal = tombol popover, kosong = semua tanggal.
        ->assertSeeIn('#filter-doctor', 'Dokter: Semua')
        ->assertAttribute('#filter-doctor', 'aria-label', 'Dokter')
        ->assertSeeIn('#filter-branch', 'Cabang: Semua')
        ->assertAttribute('#filter-branch', 'aria-label', 'Cabang')
        ->assertSeeIn('#filter-date', 'Tanggal: Semua tanggal')
        // D-288: teks jumlah "1 pendaftaran" dihapus; total tetap terbaca di rentang bar info.
        ->assertSeeIn(APPROVAL_RANGE, '1–1 dari 1')
        // D-267 b: judul kolom yang dapat diurutkan tertulis dua kali di DOM (tombol ≥768px, teks <768px), jadi diperiksa lewat teks <thead>.
        ->assertScript('() => ["Pasien", "Sumber", "Sesi", "Diajukan", "Status"].every((title) => document.querySelector(\'[data-test="approval-table"] thead\').textContent.includes(title))', true)
        ->assertSeeIn("@approval-{$appointment->id}", 'Siti Aminah')
        ->assertSeeIn("@approval-{$appointment->id}", 'RM-2036-00007')
        ->assertSeeIn("@approval-{$appointment->id}", 'Online')
        ->assertSeeIn("@approval-{$appointment->id}", '10 Nov 2036')
        ->assertSeeIn("@approval-{$appointment->id}", '08.00–08.30 WIB')
        ->assertSeeIn("@approval-{$appointment->id}", 'drg. Heidi Mariska · Cabang Cempaka')
        ->assertSeeIn("@approval-{$appointment->id}", '1 Nov 2036, 09.15 WIB')
        ->assertSeeIn("[data-test=\"approval-{$appointment->id}\"] [data-slot=\"badge\"]", 'Menunggu Persetujuan')
        ->assertSeeIn("@approve-approval-{$appointment->id}", 'Setujui')
        ->assertAttribute("@approve-approval-{$appointment->id}", 'aria-label', 'Setujui pendaftaran Siti Aminah')
        ->assertAttribute("@view-approval-{$appointment->id}", 'aria-label', 'Lihat pendaftaran Siti Aminah')
        ->assertMissing('@approval-priority-alert')
        ->assertMissing('@approval-other-heading');
});

it('BOOK-17, D-121, D-122, D-288: grup Sesi hari ini/berjalan di atas dengan alert warning, sisanya di bawah judul Sesi lainnya', function () {
    $owner = approvalDoctor();
    $later = pendingApproval(approvalSession($owner), 'Budi Santoso', 'RM-2036-00001');
    $running = pendingApproval(runningApprovalSession($owner), 'Siti Aminah', 'RM-2036-00002');

    $page = approvalPage()
        ->assertSeeIn('@approval-priority-alert', 'Sesi hari ini/berjalan')
        ->assertSeeIn('@approval-priority-alert', '1 pendaftaran menunggu untuk sesi hari ini atau yang sedang berjalan. Setujui atau tolak sebelum sesi berakhir.')
        ->assertAttribute('@approval-priority-alert', 'role', 'status')
        ->assertSeeIn('@approval-other-heading', 'Sesi lainnya')
        ->assertSeeIn(APPROVAL_RANGE, '1–2 dari 2');

    expect($page->script('() => document.querySelector(\'[data-test="approval-priority-alert"]\').className'))->toContain('bg-warning-soft')
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="approval-priority-table"] tbody tr\')].map((row) => row.dataset.test)'))
        ->toBe(["approval-{$running->id}"])
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="approval-table"] tbody tr\')].map((row) => row.dataset.test)'))
        ->toBe(["approval-{$later->id}"])
        ->and($page->script('() => { const alert = document.querySelector(\'[data-test="approval-priority-alert"]\'); const other = document.querySelector(\'[data-test="approval-other-heading"]\'); return !! (alert.compareDocumentPosition(other) & Node.DOCUMENT_POSITION_FOLLOWING); }'))
        ->toBeTrue();
});

it('BOOK-14, D-122, D-288, D-290: state kosong persis di dalam tabel, rentang "0 dari 0", paginasi tetap tampil', function () {
    approvalDoctor();

    approvalPage()
        ->assertSeeIn('@approval-empty', 'Tidak ada pendaftaran yang menunggu persetujuan.')
        ->assertPresent('[data-test="approval-table"] tbody tr [data-test="approval-empty"]')
        ->assertSeeIn(APPROVAL_RANGE, '0 dari 0')
        ->assertMissing('@approval-priority-alert')
        ->assertPresent(APPROVAL_PAGINATION)
        ->assertAttribute(APPROVAL_PAGINATION.' button[aria-label="Ke halaman berikutnya"]', 'disabled', '');
});

it('D-121, D-122, D-291, D-292: filter dokter, cabang, dan tanggal (popover kalender) langsung diterapkan lewat URL; "Hapus tanggal" kembali ke semua', function () {
    $owner = approvalDoctor();
    $practice = DoctorBranch::query()->where('doctor_id', $owner->doctor->id)->sole();
    $kept = pendingApproval(approvalSession($owner), 'Siti Aminah', 'RM-2036-00001');
    $other = pendingApproval(approvalSession($owner, '2036-11-12 01:00:00', '2036-11-12 01:30:00'), 'Budi Santoso', 'RM-2036-00002');

    // D-292: kalender popover dibuka pada bulan tanggal yang berlaku, jadi halaman dibuka dengan tanggal di bulan fixture.
    $page = approvalPage('?date=2036-11-12')
        ->assertSeeIn('#filter-date', 'Tanggal: 12 Nov 2036')
        ->assertPresent("@approval-{$other->id}")
        ->assertMissing("@approval-{$kept->id}")
        ->click('#filter-doctor')
        ->click('[role="option"]:has-text("drg. Heidi Mariska")')
        ->assertQueryStringHas('doctor_id', (string) $owner->doctor->id)
        ->assertSeeIn('#filter-doctor', 'Dokter: drg. Heidi Mariska')
        ->click('#filter-branch')
        ->click('[role="option"]:has-text("Cabang Cempaka")')
        ->assertQueryStringHas('branch_id', (string) $practice->branch_id)
        ->assertQueryStringHas('date', '2036-11-12')
        ->click('#filter-date')
        ->click('[data-test="approval-filter-date-popover"] td[data-day="2036-11-10"] button')
        ->assertQueryStringHas('date', '2036-11-10')
        ->assertQueryStringHas('doctor_id', (string) $owner->doctor->id)
        ->assertSeeIn('#filter-date', 'Tanggal: 10 Nov 2036')
        ->assertSeeIn(APPROVAL_RANGE, '1–1 dari 1')
        ->assertPresent("@approval-{$kept->id}")
        ->assertMissing("@approval-{$other->id}");

    $page->click('#filter-date')
        ->click('[data-test="approval-filter-date-popover"] button:has-text("Hapus tanggal")')
        ->assertQueryStringMissing('date')
        ->assertQueryStringHas('branch_id', (string) $practice->branch_id)
        ->assertSeeIn('#filter-date', 'Tanggal: Semua tanggal')
        ->assertSeeIn(APPROVAL_RANGE, '1–2 dari 2');
});

it('D-121, D-122, D-286, D-294, design/04 §7.4: rentang 10 per halaman, paginasi bernomor membuka halaman berikut dan terakhir', function () {
    $owner = approvalDoctor();
    $session = approvalSession($owner, attributes: ['capacity' => 30]);

    foreach (range(1, 21) as $i) {
        pendingApproval($session, "Pasien {$i}", sprintf('RM-2036-%05d', $i), '2036-11-01 02:'.sprintf('%02d', $i).':00');
    }

    approvalPage()
        ->assertSeeIn(APPROVAL_RANGE, '1–10 dari 21')
        ->assertCount('[data-test="approval-table"] tbody tr', 10)
        ->assertAttribute(APPROVAL_PAGINATION.' button[aria-label="Ke halaman sebelumnya"]', 'disabled', '')
        ->assertAttribute(APPROVAL_PAGINATION.' button[aria-label="Ke halaman 1"]', 'aria-current', 'page')
        ->click(APPROVAL_PAGINATION.' button[aria-label="Ke halaman berikutnya"]')
        ->assertQueryStringHas('page', '2')
        ->assertSeeIn(APPROVAL_RANGE, '11–20 dari 21')
        ->assertAttribute(APPROVAL_PAGINATION.' button[aria-label="Ke halaman 2"]', 'aria-current', 'page')
        ->click(APPROVAL_PAGINATION.' button[aria-label="Ke halaman terakhir"]')
        ->assertQueryStringHas('page', '3')
        ->assertSeeIn(APPROVAL_RANGE, '21–21 dari 21')
        ->assertAttribute(APPROVAL_PAGINATION.' button[aria-label="Ke halaman berikutnya"]', 'disabled', '')
        ->assertSee('Pasien 21');
});

it('BOOK-14, D-122: klik baris membuka sheet detail berisi pasien, sesi, sisa kuota, riwayat, dan dua aksi', function () {
    $owner = approvalDoctor();
    $session = approvalSession($owner);
    $appointment = pendingApproval($session, 'Siti Aminah', 'RM-2036-00007');
    Appointment::factory()->registered()->create(['appointment_session_id' => $session->id]);
    AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'occurred_at' => '2036-11-01 02:15:00']);

    approvalPage()
        ->click("[data-test=\"approval-{$appointment->id}\"] td:nth-child(3)")
        ->assertPresent(APPROVAL_SHEET)
        ->assertSeeIn(APPROVAL_SHEET.' h2', 'Siti Aminah')
        ->assertSeeIn(APPROVAL_SHEET, $appointment->reference_number.' · Diajukan 1 Nov 2036, 09.15 WIB')
        ->assertSeeIn(APPROVAL_SHEET.' [data-slot="sheet-header"] [data-slot="badge"]', 'Menunggu Persetujuan')
        ->assertSeeIn('@approval-sheet-patient', 'Pasien')
        ->assertSeeIn('@approval-sheet-patient', 'RM-2036-00007')
        ->assertSeeIn('@approval-sheet-patient', 'Online')
        ->assertSeeIn('@approval-sheet-session', 'drg. Heidi Mariska')
        ->assertSeeIn('@approval-sheet-session', 'Cabang Cempaka')
        ->assertSeeIn('@approval-sheet-session', '10 Nov 2036')
        ->assertSeeIn('@approval-sheet-session', '08.00–08.30 WIB')
        ->assertSeeIn('@approval-sheet-session', 'Dibuka')
        ->assertSeeIn('@approval-sheet-capacity', '3 dari 5')
        // getByText tidak peka huruf besar: judul "Sisa kuota" juga cocok, jadi label kecil diperiksa lewat teks seksi.
        ->assertScript('document.querySelector(\'[data-test="approval-sheet-capacity"]\').textContent', 'Sisa kuota3 dari 5sisa kuota')
        ->assertSeeIn('@approval-sheet-history', 'Riwayat')
        ->assertSeeIn('@approval-sheet-history', 'Status berubah')
        ->assertSeeIn('@approval-sheet-history', '— → Menunggu Persetujuan')
        ->assertSeeIn('@approval-sheet-history', '1 Nov 2036, 09.15 WIB')
        ->assertSeeIn('@sheet-approve-button', 'Setujui')
        ->assertSeeIn('@sheet-reject-button', 'Tolak')
        // MT-T4.6-03 [D-142 butir 6]: tautan "Lihat detail" ke detail pendaftaran petugas (menggantikan assertDontSeeIn lama,
        // yang menunggu halaman tujuan).
        ->assertSeeIn('@approval-sheet-detail-link', 'Lihat detail')
        ->assertAttribute('@approval-sheet-detail-link', 'href', "/staff/appointments/{$appointment->id}")
        ->click('@approval-sheet-detail-link')
        ->assertPathIs("/staff/appointments/{$appointment->id}")
        ->assertScript("document.querySelector('main h1').textContent", 'Pendaftaran '.$appointment->reference_number);
});

it('BOOK-14, D-120, D-122: Setujui di sheet menyimpan, toast menyebut nama dan nomor antrean, daftar dan badge diperbarui', function () {
    $owner = approvalDoctor();
    $session = runningApprovalSession($owner);
    $appointment = pendingApproval($session, 'Siti Aminah', 'RM-2036-00007');
    $remaining = pendingApproval($session, 'Budi Santoso', 'RM-2036-00008');

    $page = approvalPage()
        ->assertSeeIn('@nav-approvals-badge', '2')
        ->click("@view-approval-{$appointment->id}")
        ->assertPresent(APPROVAL_SHEET)
        ->click('@sheet-approve-button')
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Siti Aminah disetujui. Nomor antrean 1.')
        ->assertMissing(APPROVAL_SHEET)
        ->assertMissing("@approval-{$appointment->id}")
        ->assertPresent("@approval-{$remaining->id}")
        ->assertSeeIn('@nav-approvals-badge', '1');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($appointment->fresh()->queue_number)->toBe(1);
});

it('BOOK-14, D-120, D-122: Setujui per baris (outline sm) menyimpan dan menampilkan state kosong', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(runningApprovalSession($owner), 'Siti Aminah', 'RM-2036-00007');

    $page = approvalPage();

    // ui/button tidak memberi atribut varian: kelas `border-input` = varian outline (design/04 §1).
    expect($page->script("() => document.querySelector('[data-test=\"approve-approval-{$appointment->id}\"]').className"))->toContain('border-input');

    $page->click("@approve-approval-{$appointment->id}")
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Siti Aminah disetujui. Nomor antrean 1.')
        ->assertSeeIn('@approval-empty', 'Tidak ada pendaftaran yang menunggu persetujuan.')
        ->assertMissing('@nav-approvals-badge');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered);
});

it('BOOK-14, D-120, D-122, design/04 §8.1: Tolak membuka dialog alasan wajib; galat di bawah field; sukses toast dan tersimpan', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(approvalSession($owner), 'Siti Aminah', 'RM-2036-00007');

    $page = approvalPage()->click("@view-approval-{$appointment->id}")->assertPresent(APPROVAL_SHEET);

    expect($page->script('() => getComputedStyle(document.querySelector(\'[data-test="sheet-reject-button"]\')).color'))
        ->not->toBe($page->script('() => getComputedStyle(document.querySelector(\'[data-test="sheet-approve-button"]\')).color'))
        ->and($page->script('() => document.querySelector(\'[data-test="sheet-reject-button"]\').className'))->toContain('text-danger-foreground');

    $page->click('@sheet-reject-button')
        ->assertPresent(REJECT_DIALOG)
        ->assertSeeIn(REJECT_DIALOG, 'Tolak pendaftaran Siti Aminah?')
        ->assertSeeIn(REJECT_DIALOG, 'Pasien akan menerima notifikasi beserta alasannya.')
        ->assertSeeIn('label[for="rejection_reason"]', 'Alasan penolakan')
        ->assertAttribute('#rejection_reason', 'maxlength', '255')
        ->assertSeeIn('@cancel-reject-button', 'Kembali')
        ->assertSeeIn('@confirm-reject-button', 'Tolak')
        ->assertScript('document.activeElement.dataset.test', 'cancel-reject-button')
        ->click('@confirm-reject-button')
        ->assertSeeIn('#rejection_reason-error', 'Alasan penolakan wajib diisi.')
        ->assertAttribute('#rejection_reason', 'aria-invalid', 'true')
        ->assertAttribute('#rejection_reason', 'aria-describedby', 'rejection_reason-error')
        ->assertScript('document.activeElement.id', 'rejection_reason')
        ->assertMissing('[data-sonner-toast]');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::PendingApproval);

    $page->fill('#rejection_reason', 'Dokter berhalangan')
        ->click('@confirm-reject-button')
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Siti Aminah ditolak.')
        ->assertMissing(REJECT_DIALOG)
        ->assertMissing(APPROVAL_SHEET)
        ->assertSeeIn('@approval-empty', 'Tidak ada pendaftaran yang menunggu persetujuan.');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and($appointment->fresh()->rejection_reason)->toBe('Dokter berhalangan');
});

it('D-120, D-122, design/04 §1: sesi ditutup — Setujui nonaktif di baris dan sheet dengan alasan terlihat; Tolak tetap ada', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(approvalSession($owner, attributes: ['state' => SessionState::Closed]), 'Siti Aminah', 'RM-2036-00007');

    approvalPage()
        ->assertAttribute("@approve-approval-{$appointment->id}", 'disabled', '')
        ->click("@view-approval-{$appointment->id}")
        ->assertPresent(APPROVAL_SHEET)
        ->assertAttribute('@sheet-approve-button', 'disabled', '')
        ->assertSeeIn('@sheet-approve-hint', 'Sesi sudah ditutup atau selesai. Pendaftaran ini hanya dapat ditolak.')
        ->assertSeeIn('@approval-sheet-session', 'Ditutup')
        ->assertPresent('@sheet-reject-button');
});

it('08-testing §5A, D-114, design/04 §8.1: keyboard — fokus terlihat, Enter membuka sheet, fokus terkurung, Esc kembali; dialog tolak fokus awal Kembali dan Esc kembali ke Tolak', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(approvalSession($owner), 'Siti Aminah', 'RM-2036-00007');

    $page = approvalPage();
    $page->script("() => document.querySelector('[data-test=\"view-approval-{$appointment->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->script("() => document.querySelector('[data-test=\"approve-approval-{$appointment->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys("@view-approval-{$appointment->id}", ['Enter'])
        ->assertPresent(APPROVAL_SHEET)
        ->assertScript('document.querySelector(\'[data-test="approval-sheet"]\').contains(document.activeElement)', true);

    for ($i = 0; $i < 8; $i++) {
        $page->keys(APPROVAL_SHEET, ['Tab']);
        $page->assertScript('document.querySelector(\'[data-test="approval-sheet"]\').contains(document.activeElement)', true);
    }

    $page->script('() => document.querySelector(\'[data-test="sheet-reject-button"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@sheet-reject-button', ['Enter'])
        ->assertPresent(REJECT_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'cancel-reject-button')
        // Escape yang ditekan saat dialog masih beranimasi tidak menutupnya (D-111 b): tunggu animasi selesai.
        ->assertScript('document.querySelector(\'[data-test="reject-dialog"]\').getAnimations().length === 0', true)
        ->keys(REJECT_DIALOG, ['Escape'])
        ->assertMissing(REJECT_DIALOG)
        ->assertPresent(APPROVAL_SHEET)
        ->assertScript('document.activeElement.dataset.test', 'sheet-reject-button')
        ->assertScript('document.querySelector(\'[data-test="approval-sheet"]\').getAnimations().length === 0', true)
        ->keys(APPROVAL_SHEET, ['Escape'])
        ->assertMissing(APPROVAL_SHEET)
        ->assertScript('document.activeElement.dataset.test', "view-approval-{$appointment->id}");
});

it('design/04 §7.1a, NFR-01: nama pasien panjang yang patah baris tidak menimpa No. RM di sel Pasien (390/768/1024/1440)', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(approvalSession($owner), 'Siti Aminah Binti Abdullah Rahman', 'RM-2036-00007');

    $page = visit('/staff/approvals');

    foreach ([390, 768, 1024, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("@view-approval-{$appointment->id}");

        // Teks nama berada di dalam kotak tombolnya, dan kotak anak-anak sel Pasien tidak saling menimpa.
        expect($page->script("() => { const button = document.querySelector('[data-test=\"view-approval-{$appointment->id}\"]'); const text = document.createRange(); text.selectNodeContents(button); return Math.round(text.getBoundingClientRect().bottom) <= Math.round(button.getBoundingClientRect().bottom); }"))
            ->toBeTrue("lebar {$width}: teks nama di dalam tombol")
            ->and($page->script("() => { const cell = document.querySelector('[data-test=\"view-approval-{$appointment->id}\"]').closest('td'); const boxes = [...cell.children].map((child) => child.getBoundingClientRect()).sort((a, b) => a.top - b.top); return boxes.every((box, index) => index === 0 || Math.round(boxes[index - 1].bottom) <= Math.round(box.top)); }"))
            ->toBeTrue("lebar {$width}: anak sel Pasien tidak saling menimpa");
    }
});

it('NFR-01, design/03 §6, design/04 §1: tanpa scroll horizontal, satu h1, target sentuh, daftar dua baris di ponsel, sheet tanpa scroll horizontal', function () {
    $owner = approvalDoctor('Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak');
    $running = pendingApproval(runningApprovalSession($owner), 'Siti Aminah Binti Abdullah Rahman', 'RM-2036-00007');
    $later = pendingApproval(approvalSession($owner), 'Budi Santoso', 'RM-2036-00008');

    $page = visit('/staff/approvals');

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga sheet yang terbuka di lebar sebelumnya tertutup lagi.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Persetujuan pendaftaran')
            ->assertSeeIn("@approval-{$running->id}", 'Siti Aminah Binti Abdullah Rahman');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(approvalHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.getElementById("filter-date").getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.getElementById("filter-doctor").getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"approve-approval-{$later->id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}")
            // Kolom aksi tidak terpotong lembar konten (design/04 §7.1 posisi tetap paling kanan).
            ->and($page->script("() => document.querySelector('[data-test=\"approve-approval-{$later->id}\"]').getBoundingClientRect().right <= document.querySelector('[data-test=\"approval-table\"]').parentElement.getBoundingClientRect().right"))
            ->toBeTrue("lebar {$width}")
            ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test="approval-table"] thead\')).position'))
            ->toBe($width < 768 ? 'absolute' : 'static', "lebar {$width}");

        if ($width < 768) {
            expect($page->script("() => document.querySelector('[data-test=\"approval-{$later->id}\"]').getBoundingClientRect().height"))
                ->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        $page->click("@view-approval-{$running->id}")->assertPresent(APPROVAL_SHEET);
        expect($page->script(approvalHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="sheet-approve-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
    }
});

it('design/03 §2.1, D-122: menu Persetujuan di grup Hari ini dengan badge neutral hitungan, aktif di halamannya, dan membuka halaman', function () {
    $owner = approvalDoctor();
    $session = approvalSession($owner);
    pendingApproval($session, 'Siti Aminah', 'RM-2036-00007');
    pendingApproval($session, 'Budi Santoso', 'RM-2036-00008');

    $page = approvalPage()
        ->assertSeeIn(APPROVAL_SIDEBAR_NAV, 'Persetujuan')
        ->assertAttribute(APPROVAL_SIDEBAR_NAV, 'href', '/staff/approvals')
        ->assertAttribute(APPROVAL_SIDEBAR_NAV, 'aria-label', 'Persetujuan, 2 menunggu')
        ->assertSeeIn('@nav-approvals-badge', '2')
        ->assertAttribute('[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-approvals');

    expect($page->script('() => document.querySelector(\'[data-test="nav-approvals-badge"]\').className'))->toContain('bg-muted');

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click(APPROVAL_SIDEBAR_NAV)
        ->assertPathIs('/staff/approvals')
        ->assertNoJavaScriptErrors();
});
