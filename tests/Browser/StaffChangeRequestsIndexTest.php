<?php

use App\Enums\ChangeRequestStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;

require_once __DIR__.'/ExpandableTextHelpers.php';

/**
 * MED-04, MED-05, domains/06-clinical-records/spec.md §4.5 dan domains/06-clinical-records/ui.md §1 Approval klinis; halaman `staff/change-requests/index` (MT-T6.4-02 bagian B): domains/06-clinical-records/ui.md §2.5
 * (tab tautan `Menunggu | Selesai`; tabel pasien, field, pengaju, waktu, badge; sheet perbandingan "Sebelum"/"Sesudah"
 * berlatar `--danger-soft`/`--success-soft`, alasan; dokter "Setujui" di sheet + "Tolak" outline merah → dialog; asisten
 * melihat pengajuannya beserta alasan penolakan), design/03-layout-navigation-sidebar.md §2.1 (item "Permintaan perubahan" + hitungan dokter),
 * design/04-components/02-cards-alerts-badges.md §8.2, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/04-components/05-overlays-feedback.md §1, §2, §7, design/06-accessibility.md §Fokus keyboard, kontrak D-175/D-176, teks D-177. Props, scope, filter 422 dan
 * otorisasi sudah dibuktikan Feature (`ChangeRequestIndexTest`, `ReviewMedicalChangeRequestTest`); isi komponen per elemen
 * di Vitest `resources/js/components/change-requests/*.test.tsx`. Di sini hanya alur ujung-ke-ujung, warna terhitung,
 * keyboard dan K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar [D-111]).
 */
const CHANGE_REQUEST_SHEET = '[data-test="change-request-sheet"]';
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

it('MED-04, MED-05, domains/06-clinical-records/ui.md §2.5, D-175, D-177 b/c, D-288: sheet perbandingan Sebelum/Sesudah berlatar token → Setujui → toast, catatan aktif berubah, baris dan hitungan hilang', function () {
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

it('MT-T6.5-02, D-178, D-180 g, domains/06-clinical-records/ui.md §2.5: sheet perbandingan Odontogram — hanya baris berbeda di "Sebelum"/"Sesudah" berlatar token + "N entri lain tidak berubah."', function () {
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

it('MED-05, domains/06-clinical-records/spec.md §4.5, design/04-components/05-overlays-feedback.md §1, D-177 b: Tolak → dialog bernama pasien, fokus awal Kembali, catatan wajib (galat + fokus) → toast, baris hilang', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $request = changeRequestFor($record, $assistant);
    test()->actingAs($doctorUser);

    $page = changeRequestPage()
        ->click("@view-change-request-{$request->id}")
        ->assertScript(textColorIsDangerForeground('[data-test="reject-change-request-button"]'), true);
    $page->click('@reject-change-request-button')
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

it('D-114, design/06-accessibility.md §Fokus keyboard: keyboard — tab tautan bercincin fokus, Enter membuka sheet, fokus terkurung, Tolak → dialog lalu Esc kembali ke sheet, Esc menutup sheet dan fokus kembali ke pemicu', function () {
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

it('NFR-01, design/03-layout-navigation.md §6, design/03-layout-navigation-tab.md §7, design/04-components/01-buttons-forms.md §1, design/04-components/05-overlays-feedback.md §2, domains/06-clinical-records/ui.md §2.5 (dua kolom), K1: tabel dan sheet tanpa scroll horizontal di 390/768/1440 dengan teks panjang; Sebelum/Sesudah berdampingan; target sentuh', function () {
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

it('MED-04, MED-05, D-1028, D-1032: asisten mengusulkan "Scaling" → dokter melihat "Pilihan tindakan" sebelum dan sesudah, lalu menyetujui', function () {
    [$doctorUser, $assistant, $record] = changeRequestFixture();
    $filling = Treatment::factory()->create(['name' => 'Tambal gigi', 'sort_order' => 1]);
    $scaling = Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => 2]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $filling->id]);
    test()->actingAs($assistant);

    visit("/staff/visits/{$record->visit_id}")->resize(390, 844)->refresh()->assertNoJavaScriptErrors()
        ->click('[data-test="treatment-choices-trigger"]')
        ->click("[role=\"option\"][data-value=\"{$scaling->id}\"]")
        ->keys('[data-slot="popover-content"] [data-slot="command-input"]', ['Escape'])
        ->press('@request-change-button')
        ->assertSeeIn('@request-change-fields', 'Tindakan')
        ->fill('#reason', 'Dikerjakan sekalian.')
        ->press('@confirm-request-change-button')
        ->assertMissing('[role="dialog"]');
    $request = MedicalChangeRequest::query()->sole();
    test()->actingAs($doctorUser);

    $page = changeRequestPage(width: 390)->click("@view-change-request-{$request->id}")
        ->assertSeeIn('@change-request-comparison-treatment', 'Pilihan tindakan')
        ->assertDontSeeIn('@change-request-comparison-treatment', 'Catatan tindakan')
        ->assertSeeIn('@change-request-comparison-treatment_choices-before-value', 'Tambal gigi')
        ->assertDontSeeIn('@change-request-comparison-treatment_choices-before-value', 'Scaling')
        ->assertSeeIn('@change-request-comparison-treatment_choices-after-value', 'Tambal gigi')
        ->assertSeeIn('@change-request-comparison-treatment_choices-after-value', 'Scaling');
    expect($page->script(changeRequestHorizontalScroll()))->toBeFalse();
    $page->press('@approve-change-request-button')
        ->assertSee('Permintaan perubahan catatan medis untuk Siti Aminah berhasil disetujui.')
        ->assertNoJavaScriptErrors();

    expect($record->currentTreatments()->pluck('treatment_name')->all())->toBe(['Tambal gigi', 'Scaling']);
});

/** Catatan penolakan di batas dua baris kolom Pasien, per lebar layar. */
const CHANGE_REQUEST_BOUNDARY_NOTES = [
    768 => 'Gigi geraham bawah kiri sudah ditambal',
    800 => 'Gigi geraham bawah kiri sudah ditambal dengan bahan',
    1024 => 'Gigi geraham bawah kiri sudah ditambal',
];

it('PK-64, design/04-components/03-tables-lists.md §Tampilkan selengkapnya, D-955: catatan penolakan di kolom Pasien permintaan perubahan tidak bergoyang di 768/800/1024', function () {
    [, $assistant, $record] = changeRequestFixture();
    $request = changeRequestFor($record, $assistant, ['status' => ChangeRequestStatus::Rejected, 'review_note' => CHANGE_REQUEST_BOUNDARY_NOTES[768]]);
    test()->actingAs($assistant);
    $cell = "td:has([data-test=\"change-request-{$request->id}-review-note\"])";

    $page = changeRequestPage('?status=completed', 768);

    foreach (CHANGE_REQUEST_BOUNDARY_NOTES as $width => $text) {
        $request->update(['review_note' => $text]);
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("{$cell} button[aria-controls]");

        expect(expandableTextPositions($page, $cell))->toHaveCount(1, "lebar {$width}: kolom Pasien bergoyang");
        expect(expandableTextLines($page, "{$cell} p.break-words"))->toBe([3, 2], "lebar {$width}: teks bukan di batas dua baris");
    }
});
