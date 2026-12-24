<?php

use App\Actions\Reports\BuildOperationalReport;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayAction;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\SessionDelayHistory;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * REPORT-01..03, REPORT-07, REPORT-08; halaman `staff/reports/index` (domains/10-reports-audit/ui.md §2.1, kontrak domains/10-reports-audit/backend.md §5.1 [D-209], susunan &
 * teks D-210): h1 "Laporan", bar filter (Periode Hari|Minggu|Bulan, Tanggal mulai/akhir, Cabang, Dokter, Status, Sumber)
 * yang langsung diterapkan, tujuh kartu dua kelompok, tabel per dokter/cabang/tindakan (angka rata kanan), kosong,
 * galat rentang, tanpa bagian tindakan bila tanpa hak baca klinis, keyboard D-114, K1 390/768/1440 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar, D-111; bar filter dua baris di bawah 1536px, keputusan USER D-210). Angka layar
 * dibandingkan dengan hasil `BuildOperationalReport` untuk filter yang sama. Kontrak HTTP (izin, 422/404, props) sudah
 * dibuktikan `tests/Feature/Reports/ReportPageTest.php`; URL filter di Vitest `report-filters.test.tsx`: tidak diulang.
 * [D-402] Isi statis halaman (h1, label, kartu, tabel, kalimat kosong, tanpa bagian tindakan), galat rentang, dan menu dipindah ke
 * Vitest (`pages/staff/reports/index`, `report-filters`, `report-table`, `app-sidebar`) dan Feature `ReportPageTest`; di sini
 * tersisa angka dari Action asli, keyboard, dan K1. Waktu nyata (tanpa travelTo): data di rentang manual 2036 agar tidak bergantung tanggal hari ini.
 */
const REPORT_FROM = '2036-11-10';
const REPORT_TO = '2036-11-16';
const REPORT_URL = '/staff/reports?date_from='.REPORT_FROM.'&date_to='.REPORT_TO;

/** Dokter drg. Rina Wijaya berpraktik di Cabang Cempaka dan Cabang Melati; login sebagai dokter itu. */
function reportDoctor(): array
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Rina Wijaya']);
    $cempaka = DoctorBranch::factory()->create([
        'doctor_id' => $owner->doctor->id,
        'branch_id' => Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta'])->id,
    ]);
    $melati = DoctorBranch::factory()->create([
        'doctor_id' => $owner->doctor->id,
        'branch_id' => Branch::factory()->create(['name' => 'Cabang Melati', 'timezone' => 'Asia/Jakarta'])->id,
    ]);
    test()->actingAs($owner);

    return [$owner, $cempaka, $melati];
}

/**
 * Satu pendaftaran pada sesi praktik itu tanggal 2036-11-11 (satu sesi per praktik: Cempaka 09.00 WIB, praktik lain
 * 12.00 WIB, karena dokter tidak boleh punya dua sesi berjam mulai sama); Selesai = kunjungan + catatan medis, dengan
 * `$treatment` = tindakan bank yang dipilih dan `$note` = tulisan bebas pada kolom tindakan (D-1031).
 */
function reportAppointment(DoctorBranch $practice, AppointmentStatus $status, ?string $treatment = null, ?string $note = null): Appointment
{
    $session = AppointmentSession::query()->where('doctor_id', $practice->doctor_id)->where('branch_id', $practice->branch_id)->first();
    if ($session === null) {
        $taken = AppointmentSession::query()->where('doctor_id', $practice->doctor_id)->count();
        $startsAt = CarbonImmutable::parse('2036-11-11 02:00:00', 'UTC')->addHours(3 * $taken);
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->addHour(),
        ]);
    }
    $startsAt = CarbonImmutable::parse($session->starts_at);
    $appointment = Appointment::factory()->registered()->for($session, 'session')
        ->create(['status' => $status, 'queue_number' => $session->appointments()->count() + 1]);

    if ($status === AppointmentStatus::Completed) {
        $visit = Visit::factory()->for($appointment)->create(['started_at' => $startsAt, 'finished_at' => $startsAt->addMinutes(20)]);
        $record = MedicalRecord::factory()->for($visit)->create(['treatment' => $note]);
        if ($treatment !== null) {
            $chosen = Treatment::query()->where('name', $treatment)->first() ?? Treatment::factory()->create(['name' => $treatment]);
            MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $chosen->id]);
        }
    }

    return $appointment;
}

/**
 * Cempaka: 3 selesai (Tambal gigi ×2, Scaling) + 1 dibatalkan; Melati: 1 selesai (Tambal gigi) + 1 tidak hadir +
 * 1 terlambat (punya event late). Harapan dokumen: Selesai 4, Dibatalkan 1, Tidak Hadir 1, Terlambat 1, Terdaftar 6.
 */
function reportFixture(): array
{
    [$owner, $cempaka, $melati] = reportDoctor();
    reportAppointment($cempaka, AppointmentStatus::Completed, 'Tambal gigi');
    reportAppointment($cempaka, AppointmentStatus::Completed, 'Tambal gigi');
    reportAppointment($cempaka, AppointmentStatus::Completed, 'Scaling');
    reportAppointment($cempaka, AppointmentStatus::Cancelled);
    reportAppointment($melati, AppointmentStatus::Completed, 'Tambal gigi');
    reportAppointment($melati, AppointmentStatus::NoShow);
    $late = reportAppointment($melati, AppointmentStatus::Late);
    AppointmentEvent::factory()->for($late)->create(['to_status' => AppointmentStatus::Late]);

    return [$owner, $cempaka, $melati];
}

/** Hasil Action untuk filter yang sama dengan halaman (angka layar harus sama). */
function reportExpected(User $actor, array $filters = []): array
{
    return app(BuildOperationalReport::class)->handle([
        'period' => 'week', 'date_from' => REPORT_FROM, 'date_to' => REPORT_TO,
        'branch_id' => null, 'doctor_id' => null, 'status' => null, 'source' => null, ...$filters,
    ], $actor);
}

function reportPage(string $url = REPORT_URL, int $width = 1440, int $height = 900): mixed
{
    return visit($url)->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
}

/** Isi tabel `[data-test=$table]` sebagai [[teks kolom 1, teks kolom 2], …]. */
function reportRows(mixed $page, string $table): array
{
    return $page->script("() => [...document.querySelectorAll('[data-test=\"{$table}\"] tbody tr')].map((row) => [...row.cells].map((cell) => cell.textContent.trim()))");
}

/** Nilai kartu angka per key, urut tampil. */
function reportCards(mixed $page): array
{
    return $page->script(<<<'JS'
        () => [...document.querySelectorAll('[data-test^="report-count-"]:not([data-test$="-value"])')].map((card) => ({
            key: card.dataset.test.replace('report-count-', ''),
            label: card.querySelector('p').textContent.trim(),
            value: card.querySelector('[data-test$="-value"]').textContent.trim(),
        }))
        JS);
}

const REPORT_DATE_POPOVER = '[data-test="report-filter-date-popover"]';

/**
 * Memilih opsi filter [D-402; 06-testing-pola-browser.md §Penantian: tanpa jeda tetap: tunggu keadaan, bukan jeda]. Radix Select menulis `data-state="closed"` pada
 * pemicu sejak dipasang, jadi syarat itu sendirian sudah benar sebelum apa pun terjadi dan tidak menunggu transisi.
 * Yang ditunggu di sini: pemicu ada, tertutup, DAN daftar pilihan (`[role="listbox"]`, dirender di portal) sudah hilang
 * dari DOM, yakni animasi keluar pilihan sebelumnya selesai. `assertScript` mengulang sampai benar. Selesainya
 * kunjungan Inertia dijaga pemanggil lewat `assertQueryStringHas/Missing` sebelum pilihan berikutnya.
 */
function pickReportOption(mixed $page, string $field, string $label): mixed
{
    return $page->assertScript("() => document.querySelector('#{$field}')?.getAttribute('data-state') === 'closed' && document.querySelector('[role=\"listbox\"]') === null", true)
        ->click("#{$field}")->click('[role="option"]:has-text("'.$label.'")');
}

it('REPORT-02, REPORT-03, D-210, D-291, D-295: filter langsung diterapkan — status & cabang mengubah angka sesuai laporan, "Semua" menghapus param, tanggal mengirim rentang tanpa period, Hari mengirim period saja', function () {
    [$owner, , $melati] = reportFixture();
    $page = reportPage();

    pickReportOption($page, 'report-status', 'Dibatalkan');
    $page->assertQueryStringHas('status', 'cancelled')
        ->assertQueryStringHas('date_from', REPORT_FROM)
        ->assertSeeIn('#report-status', 'Status: Dibatalkan')
        ->assertSeeIn('@report-count-completed-value', (string) reportExpected($owner, ['status' => 'cancelled'])['counts']['completed']);
    expect(array_column(reportCards($page), 'value', 'key'))
        ->toBe(array_map('strval', reportExpected($owner, ['status' => 'cancelled'])['counts']));

    pickReportOption($page, 'report-status', 'Semua status');
    $page->assertQueryStringMissing('status');

    pickReportOption($page, 'report-branch', 'Cabang Melati');
    $page->assertQueryStringHas('branch_id', (string) $melati->branch_id)
        ->assertSeeIn('#report-branch', 'Cabang: Cabang Melati')
        ->assertSeeIn('@report-count-completed-value', '1');
    expect(array_column(reportCards($page), 'value', 'key'))
        ->toBe(array_map('strval', reportExpected($owner, ['branch_id' => $melati->branch_id])['counts']))
        ->and(reportRows($page, 'report-branches'))->toBe([['Cabang Melati', '1']]);

    // D-295: rentang dipilih lewat satu tombol popover kalender (dua tanggal) dan langsung berlaku.
    $page->click('#report-date')
        ->click(REPORT_DATE_POPOVER.' td[data-day="'.REPORT_FROM.'"] button')
        ->click(REPORT_DATE_POPOVER.' td[data-day="2036-11-12"] button')
        ->assertQueryStringHas('date_to', '2036-11-12')
        ->assertSeeIn('#report-date', 'Tanggal: 10 Nov – 12 Nov 2036')
        ->assertQueryStringHas('date_from', REPORT_FROM)
        ->assertQueryStringHas('branch_id', (string) $melati->branch_id)
        ->assertQueryStringMissing('period');

    $page->click('[data-test="report-period"] button:has-text("Hari")')
        ->assertQueryStringHas('period', 'day')
        ->assertQueryStringMissing('date_from')
        ->assertQueryStringMissing('date_to')
        ->assertQueryStringHas('branch_id', (string) $melati->branch_id)
        // Rentang hari ini–hari ini (zona klinik) = pilihan cepat "Hari ini" (D-292).
        ->assertSeeIn('#report-date', 'Tanggal: Hari ini')
        ->assertScript('() => document.querySelector(\'[data-test="report-period"] [data-state="on"]\')?.textContent', 'Hari')
        ->assertNoJavaScriptErrors();
});

it('D-114, design/06-accessibility.md §Fokus keyboard, D-295: keyboard saja — Tab ke Periode (Minggu) dengan cincin fokus, panah ke Hari lalu Enter menerapkan, Tab ke tombol rentang tanggal', function () {
    reportDoctor();
    $page = reportPage('/staff/reports');

    for ($presses = 0; $presses < 60; $presses++) {
        $page->keys('html > body', ['Tab']);
        if ($page->script('() => document.activeElement.closest(\'[data-test="report-period"]\') !== null')) {
            break;
        }
    }

    $page->assertScript('() => document.activeElement.textContent', 'Minggu')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="report-period"] [data-state="on"]', ['ArrowLeft']);
    $page->assertScript('() => document.activeElement.textContent', 'Hari');
    $page->keys('[data-test="report-period"] button:has-text("Hari")', ['Enter']);
    $page->assertQueryStringHas('period', 'day')
        ->assertScript('() => document.querySelector(\'[data-test="report-period"] [data-state="on"]\')?.textContent', 'Hari');

    $page->script('() => document.querySelector(\'[data-test="report-period"] [data-state="on"]\').focus()');
    $page->keys('[data-test="report-period"] [data-state="on"]', ['Tab']);
    $page->assertScript('() => document.activeElement.id', 'report-date')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('domains/10-reports-audit/ui.md §2.1, design/03-layout-navigation.md §6, design/04-components/02-cards-alerts-badges.md §5, K1, D-210, D-291, D-295, D-302: 390/768/1440 tanpa scroll horizontal, satu h1, kontrol ≥44px ponsel, filter dua baris rapi dan kartu satu baris di 1440, kontrol di dalam lembar tanpa menimpa/terpotong, tabel di dalam layar', function () {
    [, $cempaka] = reportFixture();
    // D-1031: satu kunjungan bertulisan bebas → baris terpanjang di tabel tindakan.
    reportAppointment($cempaka, AppointmentStatus::Completed, note: 'cabut gigi susu');
    $page = visit(REPORT_URL);

    foreach ([390 => 844, 768 => 1024, 1440 => 900] as $width => $height) {
        $page->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';
        $page->assertScript("document.querySelector('{$heading}').textContent", 'Laporan');

        // Diukur setelah font web selesai dimuat: lebar teks pilihan bergantung pada font (Plus Jakarta Sans).
        $box = $page->script(<<<'JS'
            async () => {
                await document.fonts.ready;
                const rect = (element) => element.getBoundingClientRect();
                // D-295: satu tombol rentang tanggal menggantikan dua isian tanggal.
                const controls = ['#report-date', '#report-branch', '#report-doctor', '#report-status', '#report-source']
                    .map((selector) => rect(document.querySelector(selector)));
                const segments = [...document.querySelectorAll('[data-test="report-period"] button')].map(rect);
                const cards = [...document.querySelectorAll('[data-test^="report-count-"]:not([data-test$="-value"])')].map(rect);
                const frames = [...document.querySelectorAll('[data-test="report-doctors"], [data-test="report-branches"], [data-test="report-treatments"]')].map(rect);
                const sheet = rect(document.querySelector('[data-test="report-filters"]').parentElement);
                const freeName = document.querySelector('[data-test="report-treatments"] tbody tr:last-child td:first-child');
                return {
                    freeName: freeName.textContent.trim(),
                    // Teks baris terbaca utuh: tidak terpotong di selnya, di dalam layar, dan bingkai tabel tidak menggulir.
                    freeNameWhole: freeName.scrollWidth <= freeName.clientWidth && rect(freeName).left >= 0 && rect(freeName).right <= window.innerWidth,
                    treatmentScrolls: [...document.querySelectorAll('[data-test="report-treatments"] *')]
                        .some((element) => ['auto', 'scroll'].includes(getComputedStyle(element).overflowX) && element.scrollWidth > element.clientWidth),
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                    visibleH1: [...document.querySelectorAll('h1')].filter((h) => h.offsetParent !== null).length,
                    minControlHeight: Math.round(Math.min(...controls.map((r) => r.height), ...segments.map((r) => r.height))),
                    filterTops: new Set([...controls, segments[0]].map((r) => Math.round(r.top))).size,
                    cardTops: new Set(cards.map((r) => Math.round(r.top))).size,
                    cardsInside: cards.every((r) => r.left >= 0 && r.right <= window.innerWidth),
                    framesInside: frames.every((r) => r.left >= 0 && r.right <= window.innerWidth),
                    minCardWidth: Math.round(Math.min(...cards.map((r) => r.width))),
                    // Kontrol filter di dalam lembar konten dan tidak saling menimpa; teks "Semua …" tidak terpotong.
                    // D-291 (2), D-295: pemicu filter selebar isinya (menggantikan "empat pilihan sama lebar" D-210 (a2)).
                    unfitTriggers: ['#report-branch', '#report-doctor', '#report-status', '#report-source']
                        .filter((selector) => {
                            const trigger = document.querySelector(selector);
                            return trigger.scrollWidth > trigger.clientWidth;
                        }),
                    filtersInSheet: [...controls, ...segments].every((r) => r.left >= sheet.left && r.right <= sheet.right),
                    controlsOverlap: [...controls, segments[0]].some((a, i, all) => all.some((b, j) => i !== j
                        && a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1)),
                    clippedValues: ['#report-branch', '#report-doctor', '#report-status', '#report-source']
                        .filter((selector) => {
                            const value = document.querySelector(selector + ' [data-slot="select-value"]');
                            return value.scrollWidth > value.clientWidth;
                        }),
                };
            }
            JS);

        expect($box['overflow'])->toBeFalse("lebar {$width}: scroll horizontal")
            ->and($box['freeName'])->toBe('Ditulis bebas (dari teks bebas, belum sah)', "lebar {$width}: baris teks bebas")
            ->and($box['freeNameWhole'])->toBeTrue("lebar {$width}: baris teks bebas terpotong")
            ->and($box['treatmentScrolls'])->toBeFalse("lebar {$width}: tabel tindakan menggulir")
            ->and($box['visibleH1'])->toBe(1, "lebar {$width}: h1")
            ->and($box['minControlHeight'])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}: tinggi kontrol")
            ->and($box['cardsInside'])->toBeTrue("lebar {$width}: kartu keluar layar")
            ->and($box['framesInside'])->toBeTrue("lebar {$width}: tabel keluar layar")
            ->and($box['minCardWidth'])->toBeGreaterThanOrEqual(120, "lebar {$width}: kartu terlalu sempit")
            ->and($box['filtersInSheet'])->toBeTrue("lebar {$width}: kontrol filter keluar dari lembar")
            ->and($box['controlsOverlap'])->toBeFalse("lebar {$width}: kontrol filter saling menimpa")
            ->and($box['clippedValues'])->toBe([], "lebar {$width}: teks pilihan terpotong");

        if ($width === 1440) {
            // [D-402] Dipindah dari kasus tampilan umum: angka tabel rata kanan dengan angka tabular (gaya terhitung).
            $alignments = $page->script(<<<'JS'
                () => [...document.querySelectorAll('[data-test^="report-"] table')].flatMap((table) =>
                    [...table.querySelectorAll('tr > :last-child')].map((cell) => getComputedStyle(cell).textAlign + ' ' + getComputedStyle(cell).fontVariantNumeric))
                JS);
            expect($alignments)->toHaveCount(9, "lebar {$width}: sel angka tabel")->each->toBe('right tabular-nums');

            // Keputusan USER D-210 diganti sebagian D-295: 1024–1535px bar atas dua baris; D-291 (2): pemicu filter selebar isinya.
            expect($box['filterTops'])->toBe(2, "lebar {$width}: bar filter bukan dua baris")
                ->and($box['unfitTriggers'])->toBe([], "lebar {$width}: pemicu filter tidak selebar isinya")
                ->and($box['cardTops'])->toBe(1, "lebar {$width}: kartu tidak satu baris");
        }
    }
});

it('D-764, D-770, domains/10-reports-audit/ui.md §2.1, §6, K1: kelompok "Waktu praktik" di 390/768/1440 — di bawah dua kelompok lain, empat kartu (dua baris di 390, satu baris di 768 dan 1440) sama tinggi per baris, angka sama dengan Action, tanpa scroll horizontal dan tanpa teks terpotong', function () {
    [$owner] = reportFixture();
    // D-770: dua sesi fixture (Cempaka dan Melati) ditandai jadwal mundur 40 dan 15 menit → 2 sesi, rata-rata (40+15)/2 = 27,5 → 28.
    foreach (AppointmentSession::query()->where('doctor_id', $owner->doctor->id)->orderBy('id')->get() as $index => $session) {
        SessionDelayHistory::factory()->create(['appointment_session_id' => $session->id, 'action' => SessionDelayAction::Set, 'new_minutes' => [40, 15][$index]]);
    }
    $report = reportExpected($owner);
    $expected = $report['practice_time'];
    // Fixture: empat kunjungan selesai masing-masing 20 menit dan dimulai tepat pada jam mulai sesi, jadi tidak ada yang setelah jam praktik.
    expect($expected)->toBe(['average_exam_minutes' => 20, 'after_hours_exams' => 0])
        ->and($report['session_delays'])->toBe(['marked_sessions' => 2, 'average_minutes' => 28]);
    $page = visit(REPORT_URL);

    foreach ([390 => 844, 768 => 1024, 1440 => 900] as $width => $height) {
        $page->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
        $page->assertSeeIn('#report-group-practice-time-title', 'Waktu praktik')
            ->assertSeeIn('@report-time-average_exam_minutes-value', '20 menit')
            ->assertSeeIn('@report-time-after_hours_exams-value', '0')
            ->assertSeeIn('@report-time-marked_sessions-value', '2')
            ->assertSeeIn('@report-time-average_delay_minutes-value', '28 menit');

        $box = $page->script(<<<'JS'
            async () => {
                await document.fonts.ready;
                const rect = (element) => element.getBoundingClientRect();
                const group = document.querySelector('[data-test="report-group-practice-time"]');
                const cards = [...group.querySelectorAll('[data-test^="report-time-"]:not([data-test$="-value"])')];
                const rects = cards.map(rect);
                const otherGroups = ['report-group-registrations', 'report-group-patients']
                    .map((id) => rect(document.querySelector(`[data-test="${id}"]`)));
                const tables = [...document.querySelectorAll('[data-test="report-doctors"]')].map(rect);
                return {
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                    labels: cards.map((card) => card.querySelector('p').textContent.trim()),
                    cardTops: new Set(rects.map((r) => Math.round(r.top))).size,
                    cardHeightsPerRow: Math.max(...[...new Set(rects.map((r) => Math.round(r.top)))]
                        .map((top) => new Set(rects.filter((r) => Math.round(r.top) === top).map((r) => Math.round(r.height))).size)),
                    cardsInside: rects.every((r) => r.left >= 0 && r.right <= window.innerWidth),
                    belowOtherGroups: otherGroups.every((r) => rect(group).top >= r.bottom - 1),
                    aboveTables: tables.every((r) => rect(group).bottom <= r.top + 1),
                    clipped: [...group.querySelectorAll('p')].filter((p) => p.scrollWidth > p.clientWidth).map((p) => p.textContent.trim()),
                    valueLines: [...group.querySelectorAll('[data-test$="-value"]')].map((p) => Math.round(rect(p).height / parseFloat(getComputedStyle(p).lineHeight))),
                };
            }
            JS);

        expect($box['overflow'])->toBeFalse("lebar {$width}: scroll horizontal")
            ->and($box['labels'])->toBe(['Rata-rata lama pemeriksaan', 'Diperiksa setelah jam praktik', 'Sesi jadwal mundur', 'Rata-rata jadwal mundur'], "lebar {$width}: label kartu")
            // ui.md §6: dua kolom di ponsel (dua baris), empat kolom mulai 768px (satu baris).
            ->and($box['cardTops'])->toBe($width === 390 ? 2 : 1, "lebar {$width}: jumlah baris kartu")
            ->and($box['cardHeightsPerRow'])->toBe(1, "lebar {$width}: kartu sebaris tidak sama tinggi")
            ->and($box['cardsInside'])->toBeTrue("lebar {$width}: kartu keluar layar")
            ->and($box['belowOtherGroups'])->toBeTrue("lebar {$width}: kelompok tidak di bawah dua kelompok lain")
            ->and($box['aboveTables'])->toBeTrue("lebar {$width}: kelompok tidak di atas tabel")
            ->and($box['clipped'])->toBe([], "lebar {$width}: teks kartu terpotong")
            ->and($box['valueLines'])->each->toBe(1, "lebar {$width}: angka kartu lebih dari satu baris");
    }
});
