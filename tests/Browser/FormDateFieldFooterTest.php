<?php

use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchOpeningHour;
use App\Models\BranchSessionQuota;
use App\Models\Clinic;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;

require_once __DIR__.'/DateFieldHelpers.php';
require_once __DIR__.'/AssistantCalendarHelpers.php';

/**
 * design/04-components/01-buttons-forms.md §9 (isian tanggal formulir) dan D-771: di dalam sheet atau dialog, kalender isian tanggal
 * tidak melewati tepi atas footer tombol, sehingga "Simpan" dan "Kembali" tetap terlihat dan bisa ditekan. Sepuluh tempat yang memakai
 * `DateField` di sheet atau dialog diperiksa di lima ukuran layar, dengan isian kosong dan bertanggal (isian opsional menambah tombol
 * "Hapus tanggal"). Pola K1 (06-testing-pola-browser.md §Pola K1): satu kunjungan per tempat, tiap ukuran `resize` + `refresh`.
 * Fixture mandiri (berkas test lain tidak dimuat pada proses paralel). Pesan galat menyebut tempat, ukuran, dan keadaan.
 */

/** Sheet atau dialog sudah terbuka dan diam (animasi masuk selesai). */
const FOOTER_DIALOG_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** Memilih hari pertama yang dapat dipilih di kalender yang terbuka (membuat isian bertanggal). */
const FOOTER_PICK_FIRST = '() => { document.querySelector(\'[data-slot="popover-content"] td[data-day]:not([data-outside]) button:not([disabled])\').click(); }';

/**
 * Lebar, tinggi layar yang diuji. 390x900 adalah tinggi gambar laporan user (pk65b-keluarga-sesudah-390-terbuka.png); 390x844 dan
 * 390x667 ponsel umum dan ponsel pendek; 768x1024 tablet; 1440x900 desktop (design/02-design-tokens.md §11).
 */
const FOOTER_VIEWPORTS = [[390, 844], [390, 667], [390, 900], [768, 1024], [1440, 900]];

/**
 * Tinggi kalender penuh yang terlihat tanpa pemendekan, hasil ukur sebelum perbaikan (tinggi terlihat kalender): 342 px di
 * ponsel dan 294 px mulai 768 px (sel kalender 44 dan 36 px, `--cell-size`), ditambah "Hapus tanggal" 61 dan 57 px bila isian opsional terisi.
 * Mulai 768 px kalender tidak boleh lebih pendek dari ini di tempat mana pun.
 */
const FOOTER_FULL_HEIGHT_TABLET = 294;
const FOOTER_FULL_HEIGHT_TABLET_WITH_CLEAR = 351;

/**
 * Letak kalender sebelum perbaikan pada keadaan yang tidak menutupi footer (78 dari 100 keadaan hasil ukur): [sisi, atas, bawah] px.
 * Keadaan itu tidak boleh berubah lebih dari 1 px. Keadaan yang sebelumnya menutupi footer (22) tidak punya acuan di sini.
 */
const FOOTER_BASELINE = [
    't1' => [
        '390x844' => ['kosong' => ['top', 112, 454], 'bertanggal' => ['top', 51, 454]],
        '390x667' => ['kosong' => ['top', 112, 454], 'bertanggal' => ['top', 51, 454]],
        '390x900' => ['bertanggal' => ['top', 51, 454]],
        '768x1024' => ['kosong' => ['bottom', 502, 796], 'bertanggal' => ['bottom', 502, 853]],
        '1440x900' => ['kosong' => ['bottom', 502, 796]],
    ],
    't2' => [
        '390x844' => ['kosong' => ['bottom', 366, 708]],
        '390x667' => ['kosong' => ['top', 16, 314], 'bertanggal' => ['top', 16, 314]],
        '390x900' => ['kosong' => ['bottom', 366, 708], 'bertanggal' => ['bottom', 366, 769]],
        '768x1024' => ['kosong' => ['bottom', 370, 664], 'bertanggal' => ['bottom', 370, 721]],
        '1440x900' => ['kosong' => ['bottom', 370, 664], 'bertanggal' => ['bottom', 370, 721]],
    ],
    't3' => [
        '390x844' => ['kosong' => ['bottom', 366, 708]],
        '390x667' => ['kosong' => ['top', 16, 314], 'bertanggal' => ['top', 16, 314]],
        '390x900' => ['kosong' => ['bottom', 366, 708], 'bertanggal' => ['bottom', 366, 769]],
        '768x1024' => ['kosong' => ['bottom', 370, 664], 'bertanggal' => ['bottom', 370, 721]],
        '1440x900' => ['kosong' => ['bottom', 370, 664], 'bertanggal' => ['bottom', 370, 721]],
    ],
    't4' => [
        '390x844' => ['kosong' => ['top', 279, 621], 'bertanggal' => ['top', 218, 621]],
        '390x667' => ['kosong' => ['top', 16, 350], 'bertanggal' => ['top', 16, 350]],
        '390x900' => ['kosong' => ['top', 279, 621], 'bertanggal' => ['top', 218, 621]],
        '768x1024' => ['bertanggal' => ['top', 282, 633]],
        '1440x900' => ['kosong' => ['top', 339, 633], 'bertanggal' => ['top', 282, 633]],
    ],
    't5' => [

    ],
    't6' => [
        '390x667' => ['kosong' => ['top', 16, 315], 'bertanggal' => ['top', 16, 315]],
        '390x900' => ['kosong' => ['top', 380, 722], 'bertanggal' => ['top', 380, 722]],
        '768x1024' => ['kosong' => ['top', 440, 734], 'bertanggal' => ['top', 440, 734]],
        '1440x900' => ['kosong' => ['top', 440, 734], 'bertanggal' => ['top', 440, 734]],
    ],
    't7' => [
        '390x844' => ['kosong' => ['top', 325, 667], 'bertanggal' => ['top', 325, 667]],
        '390x667' => ['kosong' => ['top', 16, 356], 'bertanggal' => ['top', 16, 356]],
        '390x900' => ['kosong' => ['top', 360, 702], 'bertanggal' => ['top', 360, 702]],
        '768x1024' => ['kosong' => ['top', 400, 694], 'bertanggal' => ['top', 400, 694]],
        '1440x900' => ['kosong' => ['top', 400, 694], 'bertanggal' => ['top', 400, 694]],
    ],
    't8' => [
        '390x844' => ['kosong' => ['bottom', 158, 500], 'bertanggal' => ['bottom', 158, 561]],
        '390x667' => ['kosong' => ['bottom', 158, 500]],
        '390x900' => ['kosong' => ['bottom', 158, 500], 'bertanggal' => ['bottom', 158, 561]],
        '768x1024' => ['kosong' => ['bottom', 142, 436], 'bertanggal' => ['bottom', 142, 493]],
        '1440x900' => ['kosong' => ['bottom', 142, 436], 'bertanggal' => ['bottom', 142, 493]],
    ],
    't9' => [
        '390x667' => ['kosong' => ['top', 16, 324], 'bertanggal' => ['top', 16, 324]],
        '390x900' => ['kosong' => ['bottom', 376, 718], 'bertanggal' => ['bottom', 376, 718]],
        '768x1024' => ['kosong' => ['bottom', 380, 674], 'bertanggal' => ['bottom', 380, 674]],
        '1440x900' => ['kosong' => ['bottom', 380, 674], 'bertanggal' => ['bottom', 380, 674]],
    ],
    't10' => [
        '390x844' => ['kosong' => ['bottom', 294, 636], 'bertanggal' => ['bottom', 294, 636]],
        '390x900' => ['kosong' => ['bottom', 294, 636], 'bertanggal' => ['bottom', 294, 636]],
        '768x1024' => ['kosong' => ['bottom', 298, 592], 'bertanggal' => ['bottom', 298, 592]],
        '1440x900' => ['kosong' => ['bottom', 298, 592], 'bertanggal' => ['bottom', 298, 592]],
    ],
];

/** Selisih letak yang masih dianggap sama (pembulatan piksel). */
const FOOTER_TOLERANCE_PX = 1;

/**
 * Mengukur kalender yang terbuka terhadap footer sheet atau dialog yang memuatnya. Dipanggil lewat pembungkus dengan selektor isian
 * tanggal (`script()` hanya menerima satu string).
 */
const FOOTER_PROBE = <<<'JS'
(dateSelector) => {
    const pop = document.querySelector('[data-slot="popover-content"]');
    const trigger = document.querySelector(dateSelector);
    const dialog = trigger.closest('[role="dialog"]');
    const footer = [...dialog.querySelectorAll('[data-slot="sheet-footer"], [data-slot="dialog-footer"], footer')].at(-1);
    const p = pop.getBoundingClientRect();
    const f = footer.getBoundingClientRect();
    const inside = (el) => { if (el === null) { return false; } const b = el.getBoundingClientRect(); return b.top >= p.top - 0.5 && b.bottom <= p.bottom + 0.5 && b.top >= 0 && b.bottom <= window.innerHeight; };
    const buttons = [...footer.querySelectorAll('button:not([disabled])')].map((b) => {
        const r = b.getBoundingClientRect();
        const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
        return { text: b.textContent.trim(), reachable: hit === b || b.contains(hit) };
    });

    return {
        side: pop.getAttribute('data-side'), top: p.top, bottom: p.bottom,
        overlaps: p.bottom > f.top && p.top < f.bottom && p.right > f.left && p.left < f.right,
        visibleHeight: Math.min(p.bottom, window.innerHeight) - Math.max(p.top, 0),
        captionVisible: inside(pop.querySelector('[class*="month_caption"], [class*="dropdowns"]')),
        firstRowVisible: inside(pop.querySelector('tbody tr')),
        hasClear: pop.textContent.includes('Hapus tanggal'),
        buttons,
    };
}
JS;

/** @return array<string, array{0: Closure, 1: string, 2: string, 3: string}> setup() => [url, open(page)]; selektor isian tanggal; selektor tombol Simpan; nama tempat */
function footerCases(): array
{
    return [
        't1' => [function (): array {
            $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Siti Aminah']);
            test()->actingAs($owner);

            return ['/family-members', fn ($page) => $page->click('@add-family-member-button')];
        }, '#birth_date', '[data-test="save-family-member-button"]', 'keluarga-tambah'],
        't2' => [function (): array {
            $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Siti Aminah']);
            $member = Patient::factory()->create(['account_user_id' => $owner->id, 'relationship_to_account' => FamilyRelationship::Child, 'name' => 'Dodi Aminah', 'birth_date' => null]);
            test()->actingAs($owner);

            return ['/family-members', fn ($page) => $page->click("@family-member-menu-{$member->id}")->click('Lengkapi identitas')];
        }, '#birth_date', '[data-test="save-identity-button"]', 'keluarga-identitas'],
        't3' => [function (): array {
            $staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
            $branch = Branch::factory()->create(['name' => 'Cabang Utama']);
            DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
            $session = AppointmentSession::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
            $owner = User::factory()->create(['name' => 'Budi Pemilik Akun', 'phone' => '6281399990000']);
            $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890', 'medical_record_number' => 'RM-2036-00001', 'nik' => '1234567890123456', 'birth_date' => null, 'gender' => 'female', 'address' => 'Jalan Fiktif 1', 'account_user_id' => $owner->id, 'relationship_to_account' => FamilyRelationship::Child]);
            Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
            test()->actingAs($staff);

            return ["/staff/patients/{$patient->id}", fn ($page) => $page->click('@patient-menu')->click('Ubah identitas')];
        }, '#birth_date', '[data-test="save-identity-button"]', 'petugas-identitas'],
        't4' => [function (): array {
            calFreezeClock();
            [, , , $session] = calFixture(['Budi Santoso' => AppointmentStatus::Registered]);

            return ['/dashboard', fn ($page) => $page->hover("@calendar-session-{$session->id}")->click('@calendar-free-space')->assertPresent(CAL_WALK_IN)
                ->click('@walk-in-new-patient')->click('[role="menuitem"]:has-text("Pasien tanpa akun")')];
        }, '#walk-in-birth-date', '[data-test="calendar-panel-walk-in"] footer button', 'walkin-panel'],
        't5' => [function (): array {
            $clinic = Clinic::factory()->create();
            $branch = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'timezone' => 'Asia/Makassar']);
            foreach ([1, 2, 3, 4, 5] as $day) {
                BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => $day, 'opens_at' => '08:00', 'closes_at' => '16:00']);
            }
            test()->actingAs(User::factory()->withCurrentConsent()->create()->assignRole('superadmin'));

            return ['/admin/branches', fn ($page) => $page->click("@branch-{$branch->id}-menu")->click("@opening-hours-branch-{$branch->id}")->assertScript(FOOTER_DIALOG_SETTLED)->click('@add-opening-exception-button')->assertPresent('[data-test="opening-exception-dialog"]')];
        }, '#date', '[data-test="save-opening-exception-button"]', 'jam-buka-dialog'],
        't6' => [function (): array {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            test()->actingAs(User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']));

            return ['/staff/delegations', fn ($page) => $page->click('@request-delegation-button')];
        }, '#requested_valid_until', '[data-test="save-delegation-request-button"]', 'delegasi-minta'],
        't7' => [function (): array {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
            test()->actingAs($owner);

            return ['/staff/delegations', fn ($page) => $page->click('@grant-delegation-button')];
        }, '#valid_until', '[data-test="save-delegation-button"]', 'delegasi-beri'],
        't8' => [function (): array {
            $doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
            $doctor = $doctorUser->doctor()->sole();
            $doctor->update(['display_name' => 'drg. Rina']);
            $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
            DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
            $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
            $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001']);
            $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
            $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => '2036-11-10 03:00:00']);
            test()->actingAs($doctorUser);

            return ["/staff/visits/{$visit->id}?tab=follow-ups", fn ($page) => $page->click('@add-follow-up-button')];
        }, '#due_on', '[data-test="save-follow-up-button"]', 'tindak-lanjut'],
        't9' => [function (): array {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
            $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
            BranchSessionQuota::factory()->create(['branch_id' => $branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            test()->actingAs($owner);

            return ['/staff/schedules?tab=exceptions', fn ($page) => $page->click('@add-exception-button')];
        }, '#date', '[data-test="save-exception-button"]', 'jadwal-pengecualian'],
        't10' => [function (): array {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $owner->doctor->update(['display_name' => 'drg. Heidi Mariska']);
            $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            test()->actingAs($owner);

            return ['/staff/sessions', fn ($page) => $page->click('@add-session-button')];
        }, '#date', '[data-test="save-session-button"]', 'sesi'],
    ];
}

it('D-771: kalender isian tanggal tidak menutupi footer sheet atau dialog, bulan/tahun dan satu baris tanggal tetap terlihat, dan letaknya di keadaan yang sudah baik tidak berubah', function (string $case) {
    [$setup, $date, , $name] = footerCases()[$case];
    [$url, $open] = $setup();

    $page = visit($url);
    foreach (FOOTER_VIEWPORTS as [$width, $height]) {
        foreach (['kosong', 'bertanggal'] as $state) {
            $where = "{$name} {$width}x{$height}, isian {$state}";

            $page->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
            $open($page);
            $page->assertScript(FOOTER_DIALOG_SETTLED);
            if ($state === 'bertanggal') {
                $page->click($date)->assertScript(DATE_FIELD_POPOVER_READY, true);
                $page->script(FOOTER_PICK_FIRST);
                $page->assertScript(DATE_FIELD_POPOVER_CLOSED, true);
            }
            $page->click($date)->assertScript(DATE_FIELD_POPOVER_READY, true);

            $m = $page->script('('.FOOTER_PROBE.')('.json_encode($date).')');

            expect($m['overlaps'])->toBeFalse("{$where}: kalender menutupi footer (kalender {$m['top']}–{$m['bottom']}, sisi {$m['side']})");
            foreach ($m['buttons'] as $button) {
                expect($button['reachable'])->toBeTrue("{$where}: tombol \"{$button['text']}\" tertutup kalender");
            }
            expect($m['captionVisible'])->toBeTrue("{$where}: bulan/tahun kalender tidak terlihat utuh")
                ->and($m['firstRowVisible'])->toBeTrue("{$where}: baris tanggal pertama tidak terlihat utuh");

            if ($width >= 768) {
                $full = $m['hasClear'] ? FOOTER_FULL_HEIGHT_TABLET_WITH_CLEAR : FOOTER_FULL_HEIGHT_TABLET;
                expect($m['visibleHeight'])->toBeGreaterThanOrEqual($full - FOOTER_TOLERANCE_PX, "{$where}: kalender lebih pendek dari sebelum perbaikan ({$m['visibleHeight']} px)");
            }

            $before = FOOTER_BASELINE[$case]["{$width}x{$height}"][$state] ?? null;
            if ($before !== null) {
                expect($m['side'])->toBe($before[0], "{$where}: sisi kalender berubah dari {$before[0]}")
                    ->and(abs($m['top'] - $before[1]))->toBeLessThanOrEqual(FOOTER_TOLERANCE_PX, "{$where}: tepi atas kalender bergeser dari {$before[1]} ke {$m['top']}")
                    ->and(abs($m['bottom'] - $before[2]))->toBeLessThanOrEqual(FOOTER_TOLERANCE_PX, "{$where}: tepi bawah kalender bergeser dari {$before[2]} ke {$m['bottom']}");
            }
        }
    }
})->with(array_keys(footerCases()));
