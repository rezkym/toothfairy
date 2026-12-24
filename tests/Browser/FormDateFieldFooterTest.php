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
use Carbon\CarbonImmutable;

require_once __DIR__.'/DateFieldHelpers.php';
require_once __DIR__.'/AssistantCalendarHelpers.php';

/**
 * design/04-components/01-buttons-forms.md §9 (isian tanggal formulir) dan D-771: di dalam sheet atau dialog, kalender isian tanggal
 * tidak melewati tepi atas footer tombol, sehingga "Simpan" dan "Kembali" tetap terlihat dan bisa ditekan. Sepuluh tempat yang memakai
 * `DateField` di sheet atau dialog diperiksa di lima ukuran layar, dengan isian kosong dan bertanggal (isian opsional menambah tombol
 * "Hapus tanggal"). Pola K1 (06-testing-pola-browser.md §Pola K1): satu kunjungan per tempat, tiap ukuran `resize` + `refresh`.
 * Fixture mandiri (berkas test lain tidak dimuat pada proses paralel). Pesan galat menyebut tempat, ukuran, dan keadaan.
 */

/** Sheet atau dialog paling atas sudah terbuka dan diam (animasi masuk selesai); pada dialog bertumpuk yang dinilai dialog teratas. */
const FOOTER_DIALOG_SETTLED = '() => { const dialogs = [...document.querySelectorAll(\'[role="dialog"]\')]; const dialog = dialogs[dialogs.length - 1]; return dialog !== undefined && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** Memilih hari pertama yang dapat dipilih di kalender yang terbuka (membuat isian bertanggal). */
const FOOTER_PICK_FIRST = '() => { document.querySelector(\'[data-slot="popover-content"] td[data-day]:not([data-outside]) button:not([disabled])\').click(); }';

/**
 * Lebar, tinggi layar yang diuji. 390x900 adalah tinggi gambar laporan user (pk65b-keluarga-sesudah-390-terbuka.png); 390x844 dan
 * 390x667 ponsel umum dan ponsel pendek; 768x1024 tablet; 1440x900 desktop (design/02-design-tokens.md §11).
 */
const FOOTER_VIEWPORTS = [[390, 844], [390, 667], [390, 900], [768, 1024], [1440, 900]];

/** Jarak kalender ke tepi layar di sisi atas dan bawah (`POPOVER_EDGE_PADDING` di `lib/popover-collision.ts`, D-771). */
const FOOTER_EDGE_PX = 16;

/** Jarak kalender ke tombol isian (`sideOffset` bawaan `ui/popover.tsx`). */
const FOOTER_SIDE_OFFSET_PX = 4;

/**
 * Bulan yang diuji: jumlah baris pekan (Senin awal pekan) di kalender. Desember 2026 berisi 5 baris, Mei 2027 berisi 6; kalender tidak
 * memakai `fixedWeeks`, jadi tinggi kalender mengikuti bulan. Lima baris diuji di semua ukuran layar, enam baris di tiga ukuran ponsel
 * (tempat paling sempit tingginya).
 */
const FOOTER_MONTH_ROWS = [5, 6];
const FOOTER_PHONE_VIEWPORT_COUNT = 3;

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
        triggerTop: trigger.getBoundingClientRect().top, triggerBottom: trigger.getBoundingClientRect().bottom,
        footerTop: f.top, innerHeight: window.innerHeight,
        naturalHeight: pop.scrollHeight + (pop.offsetHeight - pop.clientHeight),
        overlaps: p.bottom > f.top && p.top < f.bottom && p.right > f.left && p.left < f.right,
        captionVisible: inside(pop.querySelector('[class*="month_caption"], [class*="dropdowns"]')),
        firstRowVisible: inside(pop.querySelector('tbody tr')),
        buttons,
    };
}
JS;

/** @return array<string, array{0: Closure, 1: string, 2: string}> setup() => [url, open(page)]; selektor isian tanggal; nama tempat */
function footerCases(): array
{
    return [
        't1' => [function (): array {
            $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Siti Aminah']);
            test()->actingAs($owner);

            return ['/family-members', fn ($page) => $page->click('@add-family-member-button')];
        }, '#birth_date', 'keluarga-tambah'],
        't2' => [function (): array {
            $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Siti Aminah']);
            $member = Patient::factory()->create(['account_user_id' => $owner->id, 'relationship_to_account' => FamilyRelationship::Child, 'name' => 'Dodi Aminah', 'birth_date' => null]);
            test()->actingAs($owner);

            return ['/family-members', fn ($page) => $page->click("@family-member-menu-{$member->id}")->click('Lengkapi identitas')];
        }, '#birth_date', 'keluarga-identitas'],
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
        }, '#birth_date', 'petugas-identitas'],
        't4' => [function (): array {
            [, , , $session] = calFixture(['Budi Santoso' => AppointmentStatus::Registered]);

            return ['/dashboard', fn ($page) => $page->hover("@calendar-session-{$session->id}")->click('@calendar-free-space')->assertPresent(CAL_WALK_IN)
                ->click('@walk-in-new-patient')->click('[role="menuitem"]:has-text("Pasien tanpa akun")')];
        }, '#walk-in-birth-date', 'walkin-panel'],
        't5' => [function (): array {
            $clinic = Clinic::factory()->create();
            $branch = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'timezone' => 'Asia/Makassar']);
            foreach ([1, 2, 3, 4, 5] as $day) {
                BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => $day, 'opens_at' => '08:00', 'closes_at' => '16:00']);
            }
            test()->actingAs(User::factory()->withCurrentConsent()->create()->assignRole('superadmin'));

            return ['/admin/branches', fn ($page) => $page->click("@branch-{$branch->id}-menu")->click("@opening-hours-branch-{$branch->id}")->assertScript(FOOTER_DIALOG_SETTLED)->click('@add-opening-exception-button')->assertPresent('[data-test="opening-exception-dialog"]')];
        }, '#date', 'jam-buka-dialog'],
        't6' => [function (): array {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            test()->actingAs(User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']));

            return ['/staff/delegations', fn ($page) => $page->click('@request-delegation-button')];
        }, '#requested_valid_until', 'delegasi-minta'],
        't7' => [function (): array {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
            test()->actingAs($owner);

            return ['/staff/delegations', fn ($page) => $page->click('@grant-delegation-button')];
        }, '#valid_until', 'delegasi-beri'],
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
        }, '#due_on', 'tindak-lanjut'],
        't9' => [function (): array {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
            $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
            BranchSessionQuota::factory()->create(['branch_id' => $branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            test()->actingAs($owner);

            return ['/staff/schedules?tab=exceptions', fn ($page) => $page->click('@add-exception-button')];
        }, '#date', 'jadwal-pengecualian'],
        't10' => [function (): array {
            $owner = User::factory()->doctor()->withCurrentConsent()->create();
            $owner->doctor->update(['display_name' => 'drg. Heidi Mariska']);
            $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
            DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
            test()->actingAs($owner);

            return ['/staff/sessions', fn ($page) => $page->click('@add-session-button')];
        }, '#date', 'sesi'],
    ];
}

/**
 * Bulan kalender dengan `$rows` baris pekan, mulai bulan depan (cookie sesi test berlaku sampai jam server, jadi jam server tidak boleh
 * mundur dari jam nyata). Hasilnya tanggal 12 bulan itu pukul 12.00 WIB.
 */
function footerMonthWithRows(int $rows): CarbonImmutable
{
    $month = CarbonImmutable::now('Asia/Jakarta')->startOfMonth()->addMonth();

    while ((int) ceil(($month->dayOfWeekIso - 1 + $month->daysInMonth) / 7) !== $rows) {
        $month = $month->addMonth();
    }

    return $month->addDays(11)->setTime(12, 0);
}

/**
 * Letak kalender yang diharapkan menurut aturan D-771, dari letak yang terukur di halaman: batas atas 16 px dari tepi layar; batas bawah
 * = yang lebih tinggi di antara tepi atas footer dan 16 px dari tepi bawah layar; jarak ke isian 4 px. Muat di bawah isian: sisi bawah,
 * tinggi penuh. Tidak muat di bawah, muat di atas: sisi atas, tinggi penuh. Tidak muat di keduanya: sisi yang ruangnya lebih besar,
 * setinggi ruang itu.
 *
 * @param  array<string, mixed>  $m
 * @return array{0: string, 1: float, 2: float} sisi, tepi atas, tepi bawah
 */
function footerExpectedBox(array $m): array
{
    $limitBottom = min($m['footerTop'], $m['innerHeight'] - FOOTER_EDGE_PX);
    $belowTop = $m['triggerBottom'] + FOOTER_SIDE_OFFSET_PX;
    $aboveBottom = $m['triggerTop'] - FOOTER_SIDE_OFFSET_PX;
    $below = $limitBottom - $belowTop;
    $above = $aboveBottom - FOOTER_EDGE_PX;
    $height = $m['naturalHeight'];

    if ($height <= $below) {
        return ['bottom', $belowTop, $belowTop + $height];
    }

    if ($height <= $above) {
        return ['top', $aboveBottom - $height, $aboveBottom];
    }

    return $below >= $above ? ['bottom', $belowTop, $limitBottom] : ['top', FOOTER_EDGE_PX, $aboveBottom];
}

it('D-771: kalender isian tanggal tidak menutupi footer sheet atau dialog, bulan/tahun dan satu baris tanggal tetap terlihat, dan letaknya mengikuti aturan batas atas, bawah, dan sisi', function (string $case, int $rows) {
    [$setup, $date, $name] = footerCases()[$case];
    $frozen = footerMonthWithRows($rows);
    test()->travelTo($frozen);
    [$url, $open] = $setup();
    $viewports = $rows === 5 ? FOOTER_VIEWPORTS : array_slice(FOOTER_VIEWPORTS, 0, FOOTER_PHONE_VIEWPORT_COUNT);

    $page = visit($url);
    foreach ($viewports as [$width, $height]) {
        foreach (['kosong', 'bertanggal'] as $state) {
            $where = "{$name} {$width}x{$height}, isian {$state}, bulan {$rows} baris ({$frozen->format('Y-m')})";

            $page->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
            freezeBrowserDate($page, $frozen);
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

            [$side, $top, $bottom] = footerExpectedBox($m);
            expect($m['side'])->toBe($side, "{$where}: sisi kalender seharusnya {$side}")
                ->and(abs($m['top'] - $top))->toBeLessThanOrEqual(FOOTER_TOLERANCE_PX, "{$where}: tepi atas kalender {$m['top']}, seharusnya {$top}")
                ->and(abs($m['bottom'] - $bottom))->toBeLessThanOrEqual(FOOTER_TOLERANCE_PX, "{$where}: tepi bawah kalender {$m['bottom']}, seharusnya {$bottom}");
        }
    }
})->with(array_keys(footerCases()))->with(FOOTER_MONTH_ROWS);
