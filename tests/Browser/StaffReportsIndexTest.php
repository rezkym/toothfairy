<?php

use App\Actions\Reports\BuildOperationalReport;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * REPORT-01..03, REPORT-07, REPORT-08; halaman `staff/reports/index` (design/06 §4, kontrak 03 §10 [D-209], susunan &
 * teks D-210): h1 "Laporan", bar filter (Periode Hari|Minggu|Bulan, Tanggal mulai/akhir, Cabang, Dokter, Status, Sumber)
 * yang langsung diterapkan, tujuh kartu dua kelompok, tabel per dokter/cabang/tindakan (angka rata kanan), kosong,
 * galat rentang, Superadmin tanpa bagian tindakan, keyboard D-114, K1 390/768/1440 (08 §3, D-111; bar filter dua baris di bawah 1536px, keputusan USER D-210). Angka layar
 * dibandingkan dengan hasil `BuildOperationalReport` untuk filter yang sama. Kontrak HTTP (izin, 422/404, props) sudah
 * dibuktikan `tests/Feature/Reports/ReportPageTest.php`; URL filter di Vitest `report-filters.test.tsx`: tidak diulang.
 * Waktu nyata (tanpa travelTo): data di rentang manual 2036 agar tidak bergantung tanggal hari ini.
 */
const REPORT_FROM = '2036-11-10';
const REPORT_TO = '2036-11-16';
const REPORT_URL = '/staff/reports?date_from='.REPORT_FROM.'&date_to='.REPORT_TO;
const REPORT_COUNT_LABELS = ['Terdaftar', 'Selesai', 'Dibatalkan', 'Terlambat', 'Tidak Hadir', 'Pasien baru', 'Kunjungan ulang'];
const REPORT_COUNT_KEYS = ['registered', 'completed', 'cancelled', 'ever_late', 'no_show', 'new_patients', 'returning_patients'];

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
 * 12.00 WIB, karena dokter tidak boleh punya dua sesi berjam mulai sama); Selesai = kunjungan + catatan tindakan.
 */
function reportAppointment(DoctorBranch $practice, AppointmentStatus $status, ?string $treatment = null): Appointment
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
        MedicalRecord::factory()->for($visit)->create(['treatment' => $treatment]);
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

/** Jeda 0,3 dtk agar Select siap dibuka setelah kunjungan Inertia (pola SessionManagementFlowTest). */
const REPORT_DATE_POPOVER = '[data-test="report-filter-date-popover"]';

function pickReportOption(mixed $page, string $field, string $label): mixed
{
    return $page->wait(0.3)->click("#{$field}")->click('[role="option"]:has-text("'.$label.'")');
}

it('design/06 §4, REPORT-01..05, D-210, D-291, D-295: h1, bar atas (Periode, satu tombol rentang, filter berlabel di pemicu), tujuh kartu urut dengan angka = hasil laporan, tabel dokter/cabang/tindakan angka rata kanan, menu Laporan aktif', function () {
    [$owner] = reportFixture();
    $expected = reportExpected($owner);

    $page = reportPage()
        ->assertTitleContains('Laporan')
        ->assertScript('() => document.querySelector("main h1").textContent', 'Laporan')
        ->assertSeeIn('#report-period-label', 'Periode')
        // D-295: satu tombol rentang menampilkan rentang yang berlaku; teks "Tanggal mulai/akhir" tidak lagi tampil di halaman.
        ->assertSeeIn('#report-date', 'Tanggal: 10 Nov – 16 Nov 2036')
        ->assertDontSee('Tanggal mulai')
        ->assertDontSee('Tanggal akhir')
        // D-291: label di dalam pemicu ("Cabang: Semua"), nama aksesibel = label.
        ->assertSeeIn('#report-branch', 'Cabang: Semua')
        ->assertAttribute('#report-branch', 'aria-label', 'Cabang')
        ->assertSeeIn('#report-doctor', 'Dokter: Semua')
        ->assertAttribute('#report-doctor', 'aria-label', 'Dokter')
        ->assertSeeIn('#report-status', 'Status: Semua')
        ->assertAttribute('#report-status', 'aria-label', 'Status')
        ->assertSeeIn('#report-source', 'Sumber: Semua')
        ->assertAttribute('#report-source', 'aria-label', 'Sumber')
        ->assertSeeIn('#report-group-registrations-title', 'Pendaftaran')
        ->assertSeeIn('#report-group-patients-title', 'Pasien')
        ->assertSeeIn('@report-doctors', 'Kunjungan per dokter')
        ->assertSeeIn('@report-doctors', 'Dihitung dari kunjungan yang selesai.')
        ->assertSeeIn('@report-branches', 'Kunjungan per cabang')
        ->assertSeeIn('@report-treatments', 'Tindakan terbanyak');

    // Segmented Hari|Minggu|Bulan; rentang manual = tanpa pilihan aktif (D-210 b).
    expect($page->script('() => [...document.querySelectorAll(\'[data-test="report-period"] button\')].map((item) => item.textContent.trim())'))
        ->toBe(['Hari', 'Minggu', 'Bulan'])
        ->and($page->script('() => document.querySelectorAll(\'[data-test="report-period"] [data-state="on"]\').length'))->toBe(0);

    // Tujuh kartu urut design/06; angka = Action (dan harapan dokumen dari fixture).
    $cards = reportCards($page);
    expect(array_column($cards, 'label'))->toBe(REPORT_COUNT_LABELS)
        ->and(array_column($cards, 'key'))->toBe(REPORT_COUNT_KEYS)
        ->and(array_combine(array_column($cards, 'key'), array_column($cards, 'value')))
        ->toBe(array_map('strval', $expected['counts']))
        ->and($expected['counts'])->toMatchArray(['registered' => 6, 'completed' => 4, 'cancelled' => 1, 'ever_late' => 1, 'no_show' => 1]);

    // Tabel: isi = Action, kepala kolom persis, angka rata kanan tabular-nums.
    expect(reportRows($page, 'report-doctors'))
        ->toBe(array_map(fn (array $row) => [$row['doctor_name'], (string) $row['visit_count']], $expected['visits_by_doctor']))
        ->toBe([['drg. Rina Wijaya', '4']])
        ->and(reportRows($page, 'report-branches'))
        ->toBe(array_map(fn (array $row) => [$row['branch_name'], (string) $row['visit_count']], $expected['visits_by_branch']))
        ->toBe([['Cabang Cempaka', '3'], ['Cabang Melati', '1']])
        ->and(reportRows($page, 'report-treatments'))
        ->toBe(array_map(fn (array $row) => [$row['treatment'], (string) $row['visit_count']], $expected['top_treatments']))
        ->toBe([['Tambal gigi', '3'], ['Scaling', '1']])
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="report-branches"] thead th\')].map((cell) => cell.textContent.trim())'))
        ->toBe(['Cabang', 'Kunjungan'])
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="report-doctors"] thead th\')].map((cell) => cell.textContent.trim())'))
        ->toBe(['Dokter', 'Kunjungan'])
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="report-treatments"] thead th\')].map((cell) => cell.textContent.trim())'))
        ->toBe(['Tindakan', 'Kunjungan'])
        ->and($page->script('() => document.querySelectorAll("main h1").length'))->toBe(1)
        ->and($page->script('() => document.querySelectorAll(\'main button.bg-primary-gradient\').length'))->toBe(1)
        ->and($page->script('() => document.querySelector(\'[data-sidebar="menu-button"][data-test="nav-practice-reports"]\').getAttribute("href")'))->toEndWith('/staff/reports')
        ->and($page->script('() => document.querySelector(\'[data-sidebar="menu-button"][data-test="nav-practice-reports"]\').dataset.active'))->toBe('true');

    $alignments = $page->script(<<<'JS'
        () => [...document.querySelectorAll('[data-test^="report-"] table')].flatMap((table) =>
            [...table.querySelectorAll('tr > :last-child')].map((cell) => getComputedStyle(cell).textAlign + ' ' + getComputedStyle(cell).fontVariantNumeric))
        JS);
    expect($alignments)->toHaveCount(8)->each->toBe('right tabular-nums');
});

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

it('REPORT-03, D-209, D-210, D-295: rentang lebih dari 366 hari (lewat URL; kalender membatasi 366 hari) menampilkan galat server di bawah tombol rentang, terhubung aria, data lama tetap', function () {
    reportDoctor();
    $page = reportPage('/staff/reports')
        ->assertScript('() => document.querySelector(\'[data-test="report-period"] [data-state="on"]\')?.textContent', 'Minggu');

    // 1 Jan – 2 Jan 2037 = 367 hari; batas = tanggal mulai + 365 hari.
    $page->navigate('/staff/reports?date_from=2036-01-01&date_to=2037-01-02')
        ->assertSeeIn('#report-date-error', 'Tanggal akhir harus berupa tanggal sebelum atau sama dengan 2036-12-31.')
        ->assertAttribute('#report-date', 'aria-invalid', 'true')
        ->assertAttribute('#report-date', 'aria-describedby', 'report-date-error')
        ->assertSeeIn('@report-count-registered-value', '0')
        ->assertNoJavaScriptErrors();
});

it('REPORT-07, design/04 §10, D-210: tanpa data kartu bernilai 0, tabel dokter/cabang berkalimat kosong, tindakan "Tidak ada data"', function () {
    reportDoctor();
    $page = reportPage();

    expect(array_column(reportCards($page), 'value'))->toBe(array_fill(0, 7, '0'));
    $page->assertSeeIn('@report-doctors', 'Belum ada kunjungan selesai pada rentang ini.')
        ->assertSeeIn('@report-branches', 'Belum ada kunjungan selesai pada rentang ini.')
        ->assertSeeIn('@report-treatments', 'Tindakan terbanyak')
        ->assertSeeIn('@report-treatments', 'Tidak ada data')
        ->assertPresent('[data-test="report-doctors"] tbody tr [data-test="report-doctors-empty"]')
        ->assertPresent('[data-test="report-treatments"] tbody tr [data-test="report-treatments-empty"]')
        ->assertScript('() => document.querySelectorAll(\'[data-test="report-doctors"] tbody tr\').length', 1);
});

it('REPORT-08, D-208, D-209, D-210: Superadmin berizin melihat menu Laporan (grup Praktik hanya Laporan), angka seluruh klinik, tanpa bagian tindakan', function () {
    reportFixture();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    test()->actingAs($superadmin);
    $expected = reportExpected($superadmin);

    $page = reportPage()
        ->assertScript('() => document.querySelector("main h1").textContent', 'Laporan')
        ->assertPresent('[data-sidebar="menu-button"][data-test="nav-practice-reports"]')
        ->assertMissing('[data-test="nav-practice-schedules"]')
        ->assertMissing('@report-treatments')
        ->assertDontSee('Tindakan terbanyak')
        ->assertDontSee('Tidak ada data');

    expect($expected['can_view_treatments'])->toBeFalse()
        ->and(array_column(reportCards($page), 'value', 'key'))->toBe(array_map('strval', $expected['counts']))
        ->and(reportRows($page, 'report-branches'))->toBe([['Cabang Cempaka', '3'], ['Cabang Melati', '1']]);
});

it('D-114, design/07 §5, D-295: keyboard saja — Tab ke Periode (Minggu) dengan cincin fokus, panah ke Hari lalu Enter menerapkan, Tab ke tombol rentang tanggal', function () {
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

it('design/06 §4, design/03 §6, design/04 §3, K1, D-210, D-291, D-295, D-302: 390/768/1440 tanpa scroll horizontal, satu h1, kontrol ≥44px ponsel, filter dua baris rapi dan kartu satu baris di 1440, kontrol di dalam lembar tanpa menimpa/terpotong, tabel di dalam layar', function () {
    reportFixture();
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
                return {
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
            ->and($box['visibleH1'])->toBe(1, "lebar {$width}: h1")
            ->and($box['minControlHeight'])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}: tinggi kontrol")
            ->and($box['cardsInside'])->toBeTrue("lebar {$width}: kartu keluar layar")
            ->and($box['framesInside'])->toBeTrue("lebar {$width}: tabel keluar layar")
            ->and($box['minCardWidth'])->toBeGreaterThanOrEqual(120, "lebar {$width}: kartu terlalu sempit")
            ->and($box['filtersInSheet'])->toBeTrue("lebar {$width}: kontrol filter keluar dari lembar")
            ->and($box['controlsOverlap'])->toBeFalse("lebar {$width}: kontrol filter saling menimpa")
            ->and($box['clippedValues'])->toBe([], "lebar {$width}: teks pilihan terpotong");

        if ($width === 1440) {
            // Keputusan USER D-210 diganti sebagian D-295: 1024–1535px bar atas dua baris; D-291 (2): pemicu filter selebar isinya.
            expect($box['filterTops'])->toBe(2, "lebar {$width}: bar filter bukan dua baris")
                ->and($box['unfitTriggers'])->toBe([], "lebar {$width}: pemicu filter tidak selebar isinya")
                ->and($box['cardTops'])->toBe(1, "lebar {$width}: kartu tidak satu baris");
        }
    }
});
