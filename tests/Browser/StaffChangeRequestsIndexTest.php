<?php

use App\Enums\ChangeRequestStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;

/**
 * MED-04, MED-05, PRD §7.4/§11.3 Approval klinis; halaman `staff/change-requests/index` (MT-T6.4-02 bagian B): design/06 §4
 * (tab tautan `Menunggu | Selesai`; tabel pasien, field, pengaju, waktu, badge; sheet perbandingan "Sebelum"/"Sesudah"
 * berlatar `--danger-soft`/`--success-soft`, alasan; dokter "Setujui" di sheet + "Tolak" outline merah → dialog; asisten
 * melihat pengajuannya beserta alasan penolakan), design/03 §2.1 (item "Permintaan perubahan" + hitungan dokter),
 * design/04 §5.2/§7.1/§8.1/§8.2/§9.4, design/07 §5, kontrak D-175/D-176, teks D-177. Props, scope, filter 422 dan
 * otorisasi sudah dibuktikan Feature (`ChangeRequestIndexTest`, `ReviewMedicalChangeRequestTest`); isi komponen per elemen
 * di Vitest `resources/js/components/change-requests/*.test.tsx`. Di sini hanya alur ujung-ke-ujung, warna terhitung,
 * keyboard dan K1 (08 §3 [D-111]).
 */
const CHANGE_REQUEST_SHEET = '[data-test="change-request-sheet"]';
// D-291, D-294: rentang di bar info atas tabel; tombol paginasi bernomor di `change-request-pagination`.
const CHANGE_REQUEST_RANGE = '[data-test="change-request-table-info"] [data-slot="pagination-range"]';
const CHANGE_REQUEST_PAGINATION = '[data-test="change-request-pagination"]';
const REJECT_CHANGE_REQUEST_DIALOG = '[data-test="reject-change-request-dialog"]';

/**
 * Dokter "drg. Rina" (Cabang Makassar, WITA), asisten "Sari Asisten" dan kunjungan "Siti Aminah" ber-catatan medis versi 1.
 *
 * @return array{0: User, 1: User, 2: MedicalRecord, 3: Branch}
 */
function changeRequestFixture(string $patientName = 'Siti Aminah'): array
{
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $doctor = $doctorUser->doctor()->sole();
    $doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    $record = changeRequestRecord($doctor->id, $branch->id, $patientName);

    return [$doctorUser, $assistant, $record, $branch];
}

function changeRequestRecord(int $doctorId, int $branchId, string $patientName): MedicalRecord
{
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctorId, 'branch_id' => $branchId]);
    $patient = Patient::factory()->create(['name' => $patientName, 'medical_record_number' => 'RM-2036-00001']);
    $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => '2036-11-10 03:00:00']);

    return MedicalRecord::factory()->create([
        'visit_id' => $visit->id, 'complaint' => 'Gigi nyeri', 'diagnosis' => null, 'internal_note' => null, 'version' => 1,
    ]);
}

/** @param  array<string, mixed>  $attributes */
function changeRequestFor(MedicalRecord $record, User $assistant, array $attributes = []): MedicalChangeRequest
{
    return MedicalChangeRequest::factory()->create([
        'medical_record_id' => $record->id, 'requested_by_user_id' => $assistant->id, 'base_version' => $record->version,
        'before_values' => ['complaint' => 'Gigi nyeri', 'internal_note' => null],
        'proposed_values' => ['complaint' => 'Gigi nyeri saat minum dingin', 'internal_note' => 'Pasien cemas'],
        'reason' => 'Pasien menyebut keluhan tambahan.', 'created_at' => '2036-11-10 03:30:00', ...$attributes,
    ]);
}

function changeRequestPage(string $query = '', int $width = 1440): mixed
{
    return visit("/staff/change-requests{$query}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function changeRequestHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('MED-04, design/06 §4, design/03 §2.1/§7, D-177 b/d, D-288: dokter — judul, tab Menunggu aktif, tabel baris pending, hitungan sidebar "Permintaan perubahan N"', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $pending = changeRequestFor($record, $assistant);
    changeRequestFor($record, $assistant, ['proposed_values' => ['complaint' => 'Lain', 'internal_note' => null], 'created_at' => '2036-11-10 02:00:00']);
    changeRequestFor($record, $assistant, ['status' => ChangeRequestStatus::Approved, 'reviewed_at' => '2036-11-10 04:00:00']);
    test()->actingAs($doctorUser);

    $page = changeRequestPage();
    $page->assertTitleContains('Permintaan perubahan')
        ->assertScript('document.querySelector("main h1").textContent', 'Permintaan perubahan')
        ->assertSeeIn('nav[aria-label="Status permintaan perubahan"] a[aria-current="page"]', 'Menunggu')
        // D-288: teks "2 permintaan" dihapus; jumlah tetap terbaca di rentang bar info.
        ->assertSeeIn(CHANGE_REQUEST_RANGE, '1–2 dari 2')
        ->assertCount('[data-test="change-request-table"] tbody tr', 2)
        ->assertSeeIn("@change-request-{$pending->id}", 'Siti Aminah')
        ->assertSeeIn("@change-request-{$pending->id}", 'No. RM RM-2036-00001')
        ->assertSeeIn("@change-request-{$pending->id}-fields", 'Keluhan')
        ->assertSeeIn("@change-request-{$pending->id}-fields", 'Catatan internal')
        ->assertSeeIn("@change-request-{$pending->id}-requester", 'Sari Asisten')
        ->assertSeeIn("@change-request-{$pending->id}-created", '10 Nov 2036, 11.30 WITA')
        ->assertSeeIn("@change-request-{$pending->id}-status", 'Menunggu')
        ->assertSeeIn('[data-test="nav-change-requests-badge"]', '2')
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-change-requests"]', 'aria-label', 'Permintaan perubahan, 2 menunggu')
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-change-requests"]', 'data-active', 'true');
});

it('MED-05, design/06 §4, design/04 §10, D-176, D-177 b: tab Selesai ber-URL menampilkan Disetujui/Ditolak/Konflik, catatan penolakan, dan teks kosong tiap tab', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $rejected = changeRequestFor($record, $assistant, ['status' => ChangeRequestStatus::Rejected, 'review_note' => 'Data sudah benar.', 'reviewed_at' => '2036-11-10 04:00:00']);
    $conflict = changeRequestFor($record, $assistant, ['status' => ChangeRequestStatus::Conflict, 'reviewed_at' => '2036-11-10 04:10:00']);
    test()->actingAs($doctorUser);

    $page = changeRequestPage()
        ->assertSeeIn('@change-request-empty', 'Tidak ada permintaan perubahan yang menunggu persetujuan.')
        ->assertMissing('[data-test="nav-change-requests-badge"]');
    $page->click('@change-request-tab-completed')
        ->assertSeeIn('nav[aria-label="Status permintaan perubahan"] a[aria-current="page"]', 'Selesai')
        ->assertScript('window.location.search', '?status=completed')
        ->assertSeeIn("@change-request-{$rejected->id}-status", 'Ditolak')
        ->assertSeeIn("@change-request-{$rejected->id}-review-note", 'Catatan penolakan: Data sudah benar.')
        ->assertSeeIn("@change-request-{$conflict->id}-status", 'Konflik')
        ->assertNoJavaScriptErrors();

    MedicalChangeRequest::query()->delete();
    $page->refresh()->assertSeeIn('@change-request-empty', 'Belum ada permintaan perubahan yang selesai.');
});

it('MED-04, MED-05, design/06 §4, D-175, D-177 b/c, D-288: sheet perbandingan Sebelum/Sesudah berlatar token → Setujui → toast, catatan aktif berubah, baris dan hitungan hilang', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $request = changeRequestFor($record, $assistant);
    test()->actingAs($doctorUser);

    $page = changeRequestPage();
    $page->click("@view-change-request-{$request->id}")
        ->assertSeeIn(CHANGE_REQUEST_SHEET.' h2', 'Siti Aminah')
        ->assertSeeIn(CHANGE_REQUEST_SHEET, 'Permintaan perubahan catatan medis · Cabang Makassar')
        ->assertSeeIn('@change-request-sheet-reason', 'Pasien menyebut keluhan tambahan.')
        ->assertSeeIn('@change-request-comparison-complaint-before', 'Sebelum')
        ->assertSeeIn('@change-request-comparison-complaint-before', 'Gigi nyeri')
        ->assertSeeIn('@change-request-comparison-complaint-after', 'Sesudah')
        ->assertSeeIn('@change-request-comparison-complaint-after', 'Gigi nyeri saat minum dingin')
        ->assertSeeIn('@change-request-comparison-internal_note-before-value', '—');

    $colors = $page->script(<<<'JS'
        () => {
            const tone = (className) => {
                const probe = document.createElement('div');
                probe.className = className;
                document.body.append(probe);
                const color = getComputedStyle(probe).backgroundColor;
                probe.remove();
                return color;
            };
            const bg = (test) => getComputedStyle(document.querySelector(`[data-test="${test}"]`)).backgroundColor;
            return {
                before: bg('change-request-comparison-complaint-before') === tone('bg-danger-soft'),
                after: bg('change-request-comparison-complaint-after') === tone('bg-success-soft'),
            };
        }
        JS);
    expect($colors)->toBe(['before' => true, 'after' => true]);

    $page->press('@approve-change-request-button')
        ->assertSee('Permintaan perubahan catatan medis untuk Siti Aminah berhasil disetujui.')
        ->assertMissing(CHANGE_REQUEST_SHEET)
        ->assertMissing("@change-request-{$request->id}")
        ->assertMissing('[data-test="nav-change-requests-badge"]')
        // D-288: total dihapus; fokus jatuh ke wadah daftar.
        ->assertScript('document.activeElement.dataset.test', 'change-request-list')
        ->assertNoJavaScriptErrors();

    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Approved)
        ->and($record->refresh()->complaint)->toBe('Gigi nyeri saat minum dingin')
        ->and($record->internal_note)->toBe('Pasien cemas')
        ->and($record->version)->toBe(2);
});

it('MT-T6.5-02, D-178, D-180 g, design/06 §4: sheet perbandingan Odontogram — hanya baris berbeda di "Sebelum"/"Sesudah" berlatar token + "N entri lain tidak berubah."', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $caries = ToothCondition::factory()->create(['code' => 'caries', 'label' => 'Karies (berlubang)']);
    $filling = ToothCondition::factory()->create(['code' => 'filling', 'label' => 'Tambalan']);
    $healthy = ToothCondition::factory()->create(['code' => 'healthy', 'label' => 'Sehat/normal']);
    $entry = fn (int $tooth, ?string $surface, ToothCondition $condition, ?string $note = null): array => [
        'tooth_number' => $tooth, 'surface' => $surface, 'tooth_condition_id' => $condition->id, 'note' => $note,
    ];
    $request = changeRequestFor($record, $assistant, [
        'before_values' => ['odontogram' => [$entry(11, null, $healthy), $entry(36, 'occlusal', $caries)]],
        'proposed_values' => ['odontogram' => [$entry(11, null, $healthy), $entry(36, 'occlusal', $filling, 'Komposit')]],
    ]);
    test()->actingAs($doctorUser);

    $page = changeRequestPage();
    $page->assertSeeIn("@change-request-{$request->id}-fields", 'Odontogram')
        ->click("@view-change-request-{$request->id}")
        ->assertSeeIn('@change-request-comparison-odontogram', 'Odontogram')
        ->assertSeeIn('@change-request-comparison-odontogram-before', 'Gigi 36 · Oklusal/Insisal · Karies (berlubang)')
        ->assertDontSeeIn('@change-request-comparison-odontogram-before', 'Gigi 11')
        ->assertSeeIn('@change-request-comparison-odontogram-after', 'Gigi 36 · Oklusal/Insisal · Tambalan')
        ->assertSeeIn('@change-request-comparison-odontogram-after', 'Komposit')
        ->assertSeeIn('@change-request-comparison-odontogram-unchanged', '1 entri lain tidak berubah.');

    $colors = $page->script(<<<'JS'
        () => {
            const tone = (className) => {
                const probe = document.createElement('div');
                probe.className = className;
                document.body.append(probe);
                const color = getComputedStyle(probe).backgroundColor;
                probe.remove();
                return color;
            };
            const bg = (test) => getComputedStyle(document.querySelector(`[data-test="${test}"]`)).backgroundColor;
            return {
                before: bg('change-request-comparison-odontogram-before') === tone('bg-danger-soft'),
                after: bg('change-request-comparison-odontogram-after') === tone('bg-success-soft'),
                scroll: document.documentElement.scrollWidth > window.innerWidth,
            };
        }
        JS);
    expect($colors)->toBe(['before' => true, 'after' => true, 'scroll' => false]);
});

it('PRD §7.4, D-175, D-177 b: Setujui pada versi lama berujung toast warning konflik, status Konflik, catatan aktif tidak berubah', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $request = changeRequestFor($record, $assistant);
    $record->forceFill(['complaint' => 'Diubah dokter', 'version' => 2])->save();
    test()->actingAs($doctorUser);

    changeRequestPage()
        ->click("@view-change-request-{$request->id}")
        ->press('@approve-change-request-button')
        ->assertSee('Catatan medis Siti Aminah telah berubah. Permintaan ditandai konflik; asisten perlu mengajukan ulang.')
        ->assertMissing(CHANGE_REQUEST_SHEET)
        ->assertNoJavaScriptErrors();

    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Conflict)
        ->and($record->refresh()->complaint)->toBe('Diubah dokter');
});

it('D-175, design/04 §9.4, D-177 b: 422 saat Setujui (sudah diputuskan di tempat lain) tampil sebagai alert di sheet', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $request = changeRequestFor($record, $assistant);
    test()->actingAs($doctorUser);

    $page = changeRequestPage();
    $request->forceFill(['status' => ChangeRequestStatus::Rejected, 'review_note' => 'Lain.', 'reviewed_at' => now()])->save();

    $page->click("@view-change-request-{$request->id}")
        ->press('@approve-change-request-button')
        ->assertSeeIn('@change-request-error', 'Permintaan perubahan ini sudah diputuskan.')
        ->assertAttribute('@change-request-error', 'role', 'alert')
        ->assertPresent(CHANGE_REQUEST_SHEET)
        ->assertNoJavaScriptErrors();
    expect($record->refresh()->complaint)->toBe('Gigi nyeri');
});

it('MED-05, PRD §7.4, design/04 §8.1, D-177 b: Tolak → dialog bernama pasien, fokus awal Kembali, catatan wajib (galat + fokus) → toast, baris hilang', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $request = changeRequestFor($record, $assistant);
    test()->actingAs($doctorUser);

    changeRequestPage()
        ->click("@view-change-request-{$request->id}")
        ->click('@reject-change-request-button')
        ->assertSeeIn(REJECT_CHANGE_REQUEST_DIALOG.' h2', 'Tolak permintaan perubahan untuk Siti Aminah?')
        ->assertSeeIn(REJECT_CHANGE_REQUEST_DIALOG, 'Sari Asisten dapat membaca catatan ini di halaman Permintaan perubahan.')
        ->assertScript('document.activeElement.dataset.test', 'cancel-reject-change-request-button')
        ->press('@confirm-reject-change-request-button')
        ->assertSeeIn('#review_note-error', 'Catatan penolakan wajib diisi.')
        ->assertScript('document.activeElement.id', 'review_note')
        ->fill('#review_note', 'Data sudah benar.')
        ->press('@confirm-reject-change-request-button')
        ->assertSee('Permintaan perubahan catatan medis untuk Siti Aminah berhasil ditolak.')
        ->assertMissing('[role="dialog"]')
        ->assertMissing("@change-request-{$request->id}")
        ->assertNoJavaScriptErrors();

    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Rejected)
        ->and($request->review_note)->toBe('Data sudah benar.')
        ->and($record->refresh()->complaint)->toBe('Gigi nyeri');
});

it('design/06 §4 (asisten melihat pengajuannya sendiri beserta alasan penolakan), D-176 a, D-177 b/d: asisten — tanpa Setujui/Tolak, tanpa badge, catatan penolakan di tabel dan sheet', function () {
    [, $assistant, $record, $branch] = changeRequestFixture();
    $other = User::factory()->assistantOf($record->visit->doctor, $branch)->withCurrentConsent()->create(['name' => 'Asisten Lain']);
    $own = changeRequestFor($record, $assistant);
    $foreign = changeRequestFor($record, $other);
    $rejected = changeRequestFor($record, $assistant, ['status' => ChangeRequestStatus::Rejected, 'review_note' => 'Data sudah benar.', 'reviewed_at' => '2036-11-10 04:00:00']);
    test()->actingAs($assistant);

    $page = changeRequestPage();
    $page->assertPresent("@change-request-{$own->id}")
        ->assertMissing("@change-request-{$foreign->id}")
        ->assertMissing('[data-test="nav-change-requests-badge"]')
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-change-requests"]', 'aria-label', 'Permintaan perubahan')
        ->click("@view-change-request-{$own->id}")
        ->assertPresent(CHANGE_REQUEST_SHEET)
        ->assertMissing('@approve-change-request-button')
        ->assertMissing('@reject-change-request-button');

    changeRequestPage('?status=completed')
        ->assertSeeIn("@change-request-{$rejected->id}-review-note", 'Catatan penolakan: Data sudah benar.')
        ->click("@view-change-request-{$rejected->id}")
        ->assertSeeIn('@change-request-sheet-review-note', 'Data sudah benar.')
        ->assertNoJavaScriptErrors();
});

it('design/04 §7.4, D-176 b, D-177 b/f, D-286, D-294: paginator bawaan 10 — rentang "1–10 dari 21" di bar info, "Ke halaman berikutnya" ke halaman 2 dengan status tetap di URL', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    foreach (range(1, 21) as $minute) {
        changeRequestFor($record, $assistant, ['created_at' => now()->subMinutes($minute)]);
    }
    test()->actingAs($doctorUser);

    // Dibuka lewat tab "Menunggu" (URL ber-status); query itu ikut terbawa saat pindah halaman (D-176 b).
    $page = changeRequestPage('?status=pending');
    $page->assertCount('[data-test="change-request-table"] tbody tr', 10)
        ->assertSeeIn(CHANGE_REQUEST_RANGE, '1–10 dari 21')
        ->assertAttribute(CHANGE_REQUEST_PAGINATION.' button[aria-label="Ke halaman sebelumnya"]', 'disabled', '')
        ->click(CHANGE_REQUEST_PAGINATION.' button[aria-label="Ke halaman berikutnya"]')
        ->assertSeeIn(CHANGE_REQUEST_RANGE, '11–20 dari 21')
        ->assertCount('[data-test="change-request-table"] tbody tr', 10)
        ->assertScript('new URLSearchParams(window.location.search).get("page")', '2')
        ->assertScript('new URLSearchParams(window.location.search).get("status")', 'pending')
        ->click(CHANGE_REQUEST_PAGINATION.' button[aria-label="Ke halaman terakhir"]')
        ->assertSeeIn(CHANGE_REQUEST_RANGE, '21–21 dari 21')
        ->assertCount('[data-test="change-request-table"] tbody tr', 1)
        ->assertScript('new URLSearchParams(window.location.search).get("status")', 'pending')
        ->assertNoJavaScriptErrors();
});

it('D-114, design/07 §5: keyboard — tab tautan bercincin fokus, Enter membuka sheet, fokus terkurung, Tolak → dialog lalu Esc kembali ke sheet, Esc menutup sheet dan fokus kembali ke pemicu', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $request = changeRequestFor($record, $assistant);
    $trigger = "view-change-request-{$request->id}";
    test()->actingAs($doctorUser);

    $page = changeRequestPage();
    $page->script('() => document.querySelector(\'nav[aria-label="Status permintaan perubahan"] a\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->script("() => document.querySelector('[data-test=\"{$trigger}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys("@{$trigger}", ['Enter'])
        ->assertPresent(CHANGE_REQUEST_SHEET)
        ->assertScript('document.querySelector(\'[data-test="change-request-sheet"]\').contains(document.activeElement)', true);

    for ($i = 0; $i < 6; $i++) {
        $page->keys(CHANGE_REQUEST_SHEET, ['Tab']);
        $page->assertScript('document.querySelector(\'[data-test="change-request-sheet"]\').contains(document.activeElement)', true);
    }

    $page->script('() => document.querySelector(\'[data-test="reject-change-request-button"]\').focus()');
    $page->keys('@reject-change-request-button', ['Enter'])
        ->assertScript('document.activeElement.dataset.test', 'cancel-reject-change-request-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        // Escape yang ditekan saat dialog masih beranimasi tidak menutupnya (pola AppointmentApprovalFlowTest, D-111 b).
        ->assertScript('document.querySelector(\'[data-test="reject-change-request-dialog"]\').getAnimations().length === 0', true);
    $page->keys(REJECT_CHANGE_REQUEST_DIALOG, ['Escape'])
        ->assertMissing(REJECT_CHANGE_REQUEST_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'reject-change-request-button');
    $page->keys(CHANGE_REQUEST_SHEET, ['Escape'])
        ->assertMissing(CHANGE_REQUEST_SHEET)
        ->assertScript('document.activeElement.dataset.test', $trigger)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Pending);
});

it('NFR-01, design/03 §6/§7, design/04 §1/§8.2, design/06 §4 (dua kolom), K1: tabel dan sheet tanpa scroll horizontal di 390/768/1440 dengan teks panjang; Sebelum/Sesudah berdampingan; target sentuh', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture('Nama Pasien Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris');
    $long = str_repeat('Keluhan panjang untuk menguji pembungkusan teks di sheet perbandingan. ', 6);
    $request = changeRequestFor($record, $assistant, [
        'before_values' => ['complaint' => 'Gigi nyeri', 'internal_note' => null],
        'proposed_values' => ['complaint' => $long, 'internal_note' => 'Pasien cemas'],
        'reason' => str_repeat('Alasan panjang. ', 12),
    ]);
    $trigger = "[data-test=\"view-change-request-{$request->id}\"]";
    test()->actingAs($doctorUser);

    $page = visit('/staff/change-requests');

    foreach ([390, 768, 1440] as $width) {
        // refresh() menutup sheet dari lebar sebelumnya; sheet dibuka ulang di tiap lebar.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script(changeRequestHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('{$trigger}').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual($width < 768 ? 44 : 24, "lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll(\'nav[aria-label="Status permintaan perubahan"] a\')].every((a) => a.getBoundingClientRect().height >= 40)'))->toBeTrue("lebar {$width}");

        $page->click($trigger)->assertPresent(CHANGE_REQUEST_SHEET)
            ->assertScript('(() => { const r = document.querySelector(\'[data-test="change-request-sheet"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth + 1; })()', true);

        $columns = $page->script(<<<'JS'
            () => {
                const before = document.querySelector('[data-test="change-request-comparison-complaint-before"]').getBoundingClientRect();
                const after = document.querySelector('[data-test="change-request-comparison-complaint-after"]').getBoundingClientRect();
                return Math.round(before.top) === Math.round(after.top) && before.right <= after.left;
            }
            JS);
        expect($columns)->toBeTrue("lebar {$width}")
            ->and($page->script(changeRequestHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="approve-change-request-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="reject-change-request-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
    }
});

it('D-262: induk Pasien tertutup memuat badge gabungan permintaan perubahan; setelah dibuka badge pindah ke item anak', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    changeRequestFor($record, $assistant);
    changeRequestFor($record, $assistant, ['proposed_values' => ['complaint' => 'Lain', 'internal_note' => null]]);
    test()->actingAs($doctorUser);

    visit('/staff/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="nav-patients-badge"]', '2')
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-patients"]', 'aria-label', 'Pasien, 2 menunggu')
        ->assertMissing('[data-test="nav-change-requests-badge"]')
        ->click('[data-sidebar="sidebar"] [data-test="nav-patients-toggle"]')
        ->assertSeeIn('[data-test="nav-change-requests-badge"]', '2')
        ->assertMissing('[data-test="nav-patients-badge"]')
        ->assertAttribute('[data-sidebar="sidebar"] [data-test="nav-change-requests"]', 'aria-label', 'Permintaan perubahan, 2 menunggu');
});
