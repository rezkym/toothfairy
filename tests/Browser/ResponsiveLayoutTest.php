<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * 08-testing.md §5A + design/07 §5 (Reflow 1.4.10, Fokus terlihat 2.4.7).
 * Lebar uji wajib 390, 768, 1440px (design/02 §11). Ukuran layar diatur dengan
 * `resize(lebar, tinggi)` Pest Browser (pestphp.com/docs/browser-testing, bagian Element Interactions).
 * Dibuat di MT-T0.9-06 untuk login dan dashboard kosong; diperluas di microtask tiap halaman.
 */
const RESPONSIVE_WIDTHS = [390, 768, 1440];

function documentWiderThanViewport(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('NFR-01: halaman login tidak bergulir horizontal', function () {
    $page = visit('/login');

    foreach (RESPONSIVE_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}");
    }
});

it('NFR-01: dashboard kosong di kerangka aplikasi tidak bergulir horizontal', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/dashboard');

    foreach (RESPONSIVE_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->assertPresent('[data-test="app-top-bar"]');
        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}");
    }
});

it('NFR-01: fokus keyboard terlihat di halaman login', function () {
    $page = visit('/login');

    foreach (RESPONSIVE_WIDTHS as $width) {
        // refresh() memuat ulang halaman sehingga fokus kembali ke awal sebelum Tab ditekan.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->keys('html > body', 'Tab');

        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }
});

it('NFR-01: fokus keyboard terlihat di kerangka aplikasi', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->create());

    $page = visit('/dashboard');

    foreach (RESPONSIVE_WIDTHS as $width) {
        // refresh() memuat ulang halaman sehingga fokus kembali ke awal sebelum Tab ditekan.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        $page->assertPresent('[data-test="app-top-bar"]');
        $page->keys('html > body', ['Tab', 'Tab']);

        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
        expect($page->script("() => document.activeElement.closest('[data-test=\"app-top-bar\"], [data-sidebar=\"sidebar\"], [data-test=\"content-sheet\"]') !== null"))->toBeTrue("lebar {$width}");
    }
});

it('NFR-01, design/05 §5/§7 [D-119]: halaman booking dan sheet sukses tidak bergulir horizontal; sheet 440px di kanan (≥768px) atau penuh layar dari bawah (390px)', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($owner);
    $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create([
        'doctor_id' => Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya'])->id, 'branch_id' => $branch->id,
    ]);
    $tomorrow = CarbonImmutable::now('Asia/Jakarta')->addDay()->format('Y-m-d');
    // Satu sesi per lebar: tiap lebar mengirim pendaftaran sendiri, jadi sheet selalu baru dan tanpa sisa state lebar lain.
    $sessions = collect(['06:00', '11:00', '16:00'])->map(function (string $time) use ($practice, $tomorrow) {
        $startsAt = CarbonImmutable::parse("{$tomorrow} {$time}", 'Asia/Jakarta')->utc();

        return AppointmentSession::factory()->create([
            'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
        ]);
    })->all();

    $page = visit("/booking?date={$tomorrow}");

    foreach (RESPONSIVE_WIDTHS as $index => $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}, halaman booking");

        $page->click("@session-card-{$sessions[$index]->id}")->click('@booking-submit')
            ->assertSeeIn('[role="dialog"]', 'Pendaftaran terkirim');

        // Animasi masuk sheet belum punya kondisi selesai selain posisi akhir: assertScript mengulang sampai sheet di tempatnya.
        $dialog = '[role="dialog"]';
        $expectedLeft = $width >= 768 ? $width - 440 : 0;
        $page->assertScript("(() => { const r = document.querySelector('{$dialog}').getBoundingClientRect(); return Math.round(r.left) + ',' + Math.round(r.top); })()", "{$expectedLeft},0");

        $sheet = $page->script("() => { const r = document.querySelector('{$dialog}').getBoundingClientRect(); return [Math.round(r.left), Math.round(r.top), Math.round(r.width), Math.round(r.height)]; }");
        $again = $page->script("() => { const r = [...document.querySelectorAll('{$dialog} button')].find((b) => b.textContent === 'Daftar lagi').getBoundingClientRect(); return [Math.round(r.height), Math.round(r.bottom)]; }");
        $close = $page->script("() => { const r = [...document.querySelectorAll('{$dialog} button')].find((b) => b.textContent === 'Tutup').getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; }");

        expect($sheet[2])->toBe($width >= 768 ? 440 : $width, "lebar {$width}, sheet")
            ->and($sheet[3])->toBe(900, "lebar {$width}, sheet")
            ->and($again[0])->toBeGreaterThanOrEqual($width >= 768 ? 40 : 44, "lebar {$width}, Daftar lagi");

        expect($again[1])->toBeLessThanOrEqual(900, "lebar {$width}, Daftar lagi di dalam layar")
            ->and($close[0])->toBeGreaterThanOrEqual(44, "lebar {$width}, Tutup")
            ->and($close[1])->toBeGreaterThanOrEqual(44, "lebar {$width}, Tutup")
            ->and($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}, dengan sheet");
    }
});

it('NFR-01, design/06 §3, design/04 §7.2, D-36 [D-137]: Beranda pasien — daftar mendatang, badge, tombol utama, dan menu rapi di 390/768/1440 tanpa scroll horizontal', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    $this->actingAs($owner);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama Kota Padang Panjang', 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create([
        'doctor_id' => Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya Kusumawardhani, Sp.KG'])->id, 'branch_id' => $branch->id,
    ]);
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    // Nama panjang + badge terpanjang ("Menunggu Persetujuan") menguji baris yang tidak boleh terpotong; enam baris = tanpa batas 5 [D-36].
    $child = Patient::factory()->create(['account_user_id' => $owner->id, 'name' => 'Anak Pertama Dengan Nama Sangat Panjang Wijayakusuma']);
    foreach (range(1, 6) as $days) {
        $startsAt = CarbonImmutable::parse(CarbonImmutable::now('Asia/Jakarta')->addDays($days)->format('Y-m-d').' 08:00', 'Asia/Jakarta')->utc();
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
        ]);
        Appointment::factory()->create([
            'created_by_user_id' => $owner->id, 'patient_id' => $days % 2 === 0 ? $self->id : $child->id,
            'appointment_session_id' => $session->id,
            'status' => $days % 2 === 0 ? AppointmentStatus::Registered : AppointmentStatus::PendingApproval,
        ]);
    }

    $page = visit('/dashboard');

    foreach (RESPONSIVE_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn('[data-test="upcoming-appointments"] h2', 'Pendaftaran mendatang');

        $box = $page->script(<<<'JS'
            () => {
                const inside = (r) => r.left >= 0 && r.right <= window.innerWidth;
                const rows = [...document.querySelectorAll('[data-test="upcoming-appointments"] li')];
                const button = document.querySelector('[data-test="patient-home-register"]').getBoundingClientRect();
                const nav = document.querySelector('[data-test="patient-bottom-nav"]');
                return {
                    rowCount: rows.length,
                    rowsInside: rows.every((li) => inside(li.getBoundingClientRect())),
                    minRowHeight: Math.round(Math.min(...rows.map((li) => li.getBoundingClientRect().height))),
                    badgesInsideRows: rows.every((li) => {
                        const badge = li.querySelector('[data-slot="badge"]').getBoundingClientRect();
                        const row = li.getBoundingClientRect();
                        return badge.left >= row.left && badge.right <= row.right;
                    }),
                    textClipped: rows.some((li) => [...li.querySelectorAll('p, span')].some((el) => el.scrollWidth > el.clientWidth + 1)),
                    buttonHeight: Math.round(button.height),
                    buttonWidth: Math.round(button.width),
                    buttonInside: inside(button),
                    visibleH1: [...document.querySelectorAll('h1')].filter((h) => h.offsetParent !== null).length,
                    bottomNavVisible: nav !== null && nav.getBoundingClientRect().height > 0,
                    homeCurrent: nav?.querySelector('a[href$="/dashboard"]')?.getAttribute('aria-current') ?? null,
                    greetingVisible: document.querySelector('[data-test="patient-home-greeting"]').offsetParent !== null,
                };
            }
            JS);

        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}: scroll horizontal")
            ->and($box['rowCount'])->toBe(6, "lebar {$width}: semua baris tanpa batas 5")
            ->and($box['rowsInside'])->toBeTrue("lebar {$width}: baris keluar layar")
            ->and($box['minRowHeight'])->toBeGreaterThanOrEqual(64, "lebar {$width}: tinggi baris")
            ->and($box['badgesInsideRows'])->toBeTrue("lebar {$width}: badge terpotong")
            ->and($box['textClipped'])->toBeFalse("lebar {$width}: teks baris terpotong")
            ->and($box['buttonInside'])->toBeTrue("lebar {$width}: tombol keluar layar")
            ->and($box['buttonHeight'])->toBeGreaterThanOrEqual($width === 390 ? 44 : 40, "lebar {$width}: tinggi tombol")
            ->and($box['visibleH1'])->toBe(1, "lebar {$width}: jumlah h1")
            ->and($box['greetingVisible'])->toBeTrue("lebar {$width}: sapaan");

        if ($width === 390) {
            // Ponsel: tombol utama melebar penuh (design/03 §5 butir ponsel); bottom nav tampil dengan Beranda aktif.
            expect($box['buttonWidth'])->toBeGreaterThan(300, "lebar {$width}: tombol tidak melebar")
                ->and($box['bottomNavVisible'])->toBeTrue("lebar {$width}: bottom nav")
                ->and($box['homeCurrent'])->toBe('page', "lebar {$width}: Beranda aktif");
        }

        if ($width === 1440) {
            expect($box['bottomNavVisible'])->toBeFalse("lebar {$width}: bottom nav");
        }
    }
});

it('NFR-01, design/06 §4, design/03 §5/§6, design/04 §3/§7.3 [D-149]: antrean petugas — header, kartu angka, tabel/daftar dua baris, tombol utama rapi di 390/768/1440 tanpa scroll horizontal', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $staff->doctor->update(['display_name' => 'drg. Rina Wijaya Kusumawardhani, Sp.KG']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama Kota Padang Panjang', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $this->actingAs($staff);
    $startsAt = CarbonImmutable::now('UTC')->subMinutes(30)->startOfMinute();
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(3), 'capacity' => 10,
    ]);
    // Sesi kedua yang juga berjalan memunculkan pemilih sesi berteks panjang (D-149 butir 4).
    AppointmentSession::factory()->create([
        'doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id,
        'starts_at' => $startsAt->addMinutes(10), 'ends_at' => $startsAt->addHours(3), 'capacity' => 10,
    ]);
    // Nama panjang menguji baris yang tidak boleh terpotong.
    $statuses = [AppointmentStatus::Waiting, AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Completed];
    foreach ($statuses as $index => $status) {
        Appointment::factory()->registered()->create([
            'patient_id' => Patient::factory()->create(['name' => 'Pasien Dengan Nama Sangat Panjang Wijayakusuma '.($index + 1)])->id,
            'appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $index + 1, 'sort_order' => $index + 1,
            'checked_in_at' => $status === AppointmentStatus::Waiting ? now() : null,
        ]);
    }

    $page = visit('/staff/queue');

    foreach (RESPONSIVE_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertPresent('[data-test="queue-table"]');

        $box = $page->script(<<<'JS'
            () => {
                const inside = (r) => r.left >= 0 && r.right <= window.innerWidth;
                const rows = [...document.querySelectorAll('[data-test="queue-table"] tbody tr')];
                const button = document.querySelector('[data-test="queue-call-next"]').getBoundingClientRect();
                const picker = document.querySelector('#queue-session').getBoundingClientRect();
                const cards = [...document.querySelectorAll('[data-test^="queue-count-"]:not([data-test$="-value"])')]
                    .map((card) => card.getBoundingClientRect());
                const actions = [...document.querySelectorAll('[data-test^="queue-action-"], [data-test^="queue-menu-"]')]
                    .map((el) => el.getBoundingClientRect());
                return {
                    rowCount: rows.length,
                    rowsInside: rows.every((tr) => inside(tr.getBoundingClientRect())),
                    badgesInsideRows: rows.every((tr) => {
                        const badge = tr.querySelector('[data-slot="badge"]').getBoundingClientRect();
                        const row = tr.getBoundingClientRect();
                        return badge.left >= row.left && badge.right <= row.right;
                    }),
                    textClipped: rows.some((tr) => [...tr.querySelectorAll('p, span')].some((el) => el.scrollWidth > el.clientWidth + 1)),
                    theadVisible: getComputedStyle(document.querySelector('[data-test="queue-table"] thead')).position !== 'absolute',
                    cardTops: [...new Set(cards.map((r) => Math.round(r.top)))].length,
                    cardCount: cards.length,
                    minActionHeight: Math.round(Math.min(...actions.map((r) => r.height))),
                    buttonHeight: Math.round(button.height),
                    buttonWidth: Math.round(button.width),
                    buttonInside: inside(button),
                    pickerInside: inside(picker),
                    visibleH1: [...document.querySelectorAll('h1')].filter((h) => h.offsetParent !== null).length,
                };
            }
            JS);

        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}: scroll horizontal")
            ->and($box['rowCount'])->toBe(4, "lebar {$width}: jumlah baris")
            ->and($box['rowsInside'])->toBeTrue("lebar {$width}: baris keluar layar")
            ->and($box['badgesInsideRows'])->toBeTrue("lebar {$width}: badge terpotong")
            ->and($box['textClipped'])->toBeFalse("lebar {$width}: teks baris terpotong")
            ->and($box['cardCount'])->toBe(4, "lebar {$width}: kartu angka")
            // 4 angka = 4 kolom (≥768px) / 2×2 (ponsel), design/04 §3.
            ->and($box['cardTops'])->toBe($width === 390 ? 2 : 1, "lebar {$width}: baris kartu angka")
            ->and($box['theadVisible'])->toBe($width !== 390, "lebar {$width}: tabel vs daftar dua baris")
            ->and($box['minActionHeight'])->toBeGreaterThanOrEqual($width === 390 ? 44 : 32, "lebar {$width}: target sentuh aksi baris")
            ->and($box['buttonInside'])->toBeTrue("lebar {$width}: tombol keluar layar")
            ->and($box['pickerInside'])->toBeTrue("lebar {$width}: pemilih sesi keluar layar")
            ->and($box['buttonHeight'])->toBeGreaterThanOrEqual($width === 390 ? 44 : 40, "lebar {$width}: tinggi tombol")
            ->and($box['visibleH1'])->toBe(1, "lebar {$width}: jumlah h1");

        if ($width === 390) {
            // Ponsel: tombol utama melebar penuh di bawah judul (design/03 §5 butir 5).
            expect($box['buttonWidth'])->toBeGreaterThan(300, "lebar {$width}: tombol tidak melebar");
        }
    }
});

it('NFR-01, REPORT-01, design/06 §4, design/04 §3/§7.2, design/03 §5 [D-161, D-162]: dashboard petugas — kartu angka, sesi hari ini, dokter & cabang, satu tombol utama rapi di 390/768/1440 tanpa scroll horizontal', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $staff->doctor->update(['display_name' => 'drg. Rina Wijaya Kusumawardhani, Sp.KG']);
    $branches = collect(['Cabang Utama Kota Padang Panjang', 'Cabang Cempaka Bukittinggi'])
        ->map(fn (string $name) => Branch::factory()->create(['name' => $name, 'timezone' => 'Asia/Jakarta']));
    $branches->each(fn (Branch $branch) => DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]));
    $this->actingAs($staff);
    // Dua sesi yang sama-sama berjalan (tetap "hari ini" pada jam berapa pun test dijalankan); sesi terdekat = starts_at terkecil.
    $startsAt = CarbonImmutable::now('UTC')->subMinutes(30)->startOfMinute();
    $sessions = $branches->values()->map(fn (Branch $branch, int $index) => AppointmentSession::factory()->create([
        'doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id, 'capacity' => 10,
        'starts_at' => $startsAt->addMinutes($index * 10), 'ends_at' => $startsAt->addHours(3),
    ]));
    foreach ([AppointmentStatus::Waiting, AppointmentStatus::Registered, AppointmentStatus::Completed] as $index => $status) {
        Appointment::factory()->registered()->create([
            'appointment_session_id' => $sessions[0]->id, 'status' => $status,
            'queue_number' => $index + 1, 'sort_order' => $index + 1,
        ]);
    }

    $page = visit('/staff/dashboard');

    foreach (RESPONSIVE_WIDTHS as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn('[data-test="dashboard-sessions"] h2', 'Sesi hari ini')
            ->assertSeeIn('[data-test="dashboard-doctors"] h2', 'Dokter & cabang yang Anda tangani');

        $box = $page->script(<<<'JS'
            () => {
                const inside = (r) => r.left >= 0 && r.right <= window.innerWidth;
                const cards = [...document.querySelectorAll('[data-test^="dashboard-count-"]:not([data-test$="-value"])')];
                const values = [...document.querySelectorAll('[data-test^="dashboard-count-"][data-test$="-value"]')];
                const rows = [...document.querySelectorAll('[data-test="dashboard-sessions"] li')];
                const rowActions = rows.map((li) => li.querySelector('a'));
                const primary = document.querySelectorAll('[data-test="dashboard-open-queue"]');
                const button = primary[0]?.getBoundingClientRect();
                const doctorRows = [...document.querySelectorAll('[data-test="dashboard-doctors"] li[data-test^="dashboard-doctor-"]')];
                const chips = doctorRows.flatMap((li) => [...li.querySelectorAll('[data-slot="badge"]')]);
                return {
                    cardLabels: cards.map((c) => c.querySelector('p').textContent),
                    cardTops: [...new Set(cards.map((c) => Math.round(c.getBoundingClientRect().top)))].length,
                    cardsInside: cards.every((c) => inside(c.getBoundingClientRect())),
                    tabular: values.every((v) => getComputedStyle(v).fontVariantNumeric.includes('tabular-nums')),
                    rowCount: rows.length,
                    rowsInside: rows.every((li) => inside(li.getBoundingClientRect())),
                    minRowHeight: Math.round(Math.min(...rows.map((li) => li.getBoundingClientRect().height))),
                    rowActionTexts: rowActions.map((a) => a?.textContent ?? null),
                    rowActionsOutline: rowActions.every((a) => a && !a.className.includes('bg-primary') && a.className.includes('border-input')),
                    rowActionsInside: rowActions.every((a, i) => {
                        const r = a.getBoundingClientRect();
                        const row = rows[i].getBoundingClientRect();
                        return r.left >= row.left && r.right <= row.right;
                    }),
                    minRowActionHeight: Math.round(Math.min(...rowActions.map((a) => a.getBoundingClientRect().height))),
                    primaryCount: primary.length,
                    primaryFilled: document.querySelectorAll('main a.bg-primary-gradient, main button.bg-primary-gradient').length,
                    primaryText: primary[0]?.textContent ?? null,
                    primaryHref: primary[0]?.getAttribute('href') ?? null,
                    buttonHeight: Math.round(button.height),
                    buttonWidth: Math.round(button.width),
                    buttonInside: inside(button),
                    doctorCount: doctorRows.length,
                    chipTexts: chips.map((c) => c.textContent),
                    chipsInside: chips.every((c) => inside(c.getBoundingClientRect())),
                    textClipped: [...rows, ...doctorRows].some((li) => [...li.querySelectorAll('p, span')].some((el) => el.scrollWidth > el.clientWidth + 1)),
                    visibleH1: [...document.querySelectorAll('h1')].filter((h) => h.offsetParent !== null).length,
                };
            }
            JS);

        expect($page->script(documentWiderThanViewport()))->toBeFalse("lebar {$width}: scroll horizontal")
            ->and($box['cardLabels'])->toBe(['Menunggu persetujuan', 'Terdaftar hari ini', 'Sedang menunggu', 'Selesai hari ini'], "lebar {$width}: label kartu")
            // 4 angka = 4 kolom (≥768px) / 2×2 (ponsel), design/04 §3.
            ->and($box['cardTops'])->toBe($width === 390 ? 2 : 1, "lebar {$width}: baris kartu angka")
            ->and($box['cardsInside'])->toBeTrue("lebar {$width}: kartu keluar layar")
            ->and($box['tabular'])->toBeTrue("lebar {$width}: angka tabular-nums")
            ->and($box['rowCount'])->toBe(2, "lebar {$width}: baris sesi")
            ->and($box['rowsInside'])->toBeTrue("lebar {$width}: baris sesi keluar layar")
            ->and($box['minRowHeight'])->toBeGreaterThanOrEqual(64, "lebar {$width}: tinggi baris")
            ->and($box['rowActionTexts'])->toBe(['Buka antrean', 'Buka antrean'], "lebar {$width}: aksi baris")
            ->and($box['rowActionsOutline'])->toBeTrue("lebar {$width}: aksi baris bukan tombol utama")
            ->and($box['rowActionsInside'])->toBeTrue("lebar {$width}: aksi baris keluar dari baris")
            ->and($box['minRowActionHeight'])->toBeGreaterThanOrEqual($width === 390 ? 44 : 40, "lebar {$width}: tinggi aksi baris")
            ->and($box['primaryCount'])->toBe(1, "lebar {$width}: tombol Buka antrean utama")
            ->and($box['primaryFilled'])->toBe(1, "lebar {$width}: satu tombol utama per layar")
            ->and($box['primaryText'])->toBe('Buka antrean', "lebar {$width}: teks tombol utama")
            ->and($box['primaryHref'])->toBe("/staff/queue?session_id={$sessions[0]->id}", "lebar {$width}: sesi terdekat")
            ->and($box['buttonInside'])->toBeTrue("lebar {$width}: tombol keluar layar")
            ->and($box['buttonHeight'])->toBeGreaterThanOrEqual($width === 390 ? 44 : 40, "lebar {$width}: tinggi tombol")
            ->and($box['doctorCount'])->toBe(1, "lebar {$width}: baris dokter")
            ->and($box['chipTexts'])->toBe(['Cabang Utama Kota Padang Panjang', 'Cabang Cempaka Bukittinggi'], "lebar {$width}: chip cabang")
            ->and($box['chipsInside'])->toBeTrue("lebar {$width}: chip keluar layar")
            ->and($box['textClipped'])->toBeFalse("lebar {$width}: teks baris terpotong")
            ->and($box['visibleH1'])->toBe(1, "lebar {$width}: jumlah h1");

        if ($width === 390) {
            // Ponsel: tombol utama melebar penuh di bawah judul (design/03 §5 butir 5).
            expect($box['buttonWidth'])->toBeGreaterThan(300, "lebar {$width}: tombol tidak melebar");
        }

        // Keyboard saja (D-114): Tab sampai tombol utama, cincin fokus terlihat.
        for ($presses = 0; $presses < 60; $presses++) {
            $page->keys('html > body', ['Tab']);
            if ($page->script('() => document.activeElement.dataset.test') === 'dashboard-open-queue') {
                break;
            }
        }
        $page->assertScript('() => document.activeElement.dataset.test', 'dashboard-open-queue')
            ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }
});

it('design/06 §4, design/04 §10 [D-162]: dashboard petugas tanpa sesi hari ini — "Tidak ada sesi hari ini." + "Lihat jadwal", tanpa tombol utama', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    DoctorBranch::factory()->create([
        'doctor_id' => $staff->doctor->id, 'branch_id' => Branch::factory()->create(['timezone' => 'Asia/Jakarta'])->id,
    ]);
    $this->actingAs($staff);

    $page = visit('/staff/dashboard')->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="dashboard-sessions"] h2', 'Sesi hari ini')
        ->assertSeeIn('[data-test="dashboard-sessions"]', 'Tidak ada sesi hari ini.')
        ->assertAttribute('[data-test="dashboard-schedules-link"]', 'href', '/staff/schedules')
        ->assertSeeIn('[data-test="dashboard-schedules-link"]', 'Lihat jadwal')
        ->assertMissing('[data-test="dashboard-open-queue"]');

    expect($page->script('() => document.querySelectorAll(\'[data-test="dashboard-sessions"] li\').length'))->toBe(0);
});
