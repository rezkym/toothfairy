<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\SessionChanged;
use Spatie\Activitylog\Models\Activity;

/**
 * SCHED-06, SCHED-08, SCHED-09; halaman `staff/sessions/index` (design/06 §4, teks & pola D-102): filter tanggal/dokter/cabang,
 * tabel design/04 §7.1 + design/03 §6, badge SessionState design/04 §5.2, sheet design/04 §8.2, field design/04 §2.1,
 * menu "Sesi" design/03 §2.1; kontrak D-100 (03-system-design §2.2). SCHED-12: badge "Terdampak" + daftar baca-saja di sheet Ubah sesi
 * (MT-T3.4-02, kontrak D-103, tampilan D-104).
 */
const SESSION_SIDEBAR_NAV = '[data-sidebar="sidebar"] [data-test="nav-practice-sessions"]';
const SESSION_TABLE = '[data-test="session-table"]';
const SESSION_DATE = '2036-11-10';

/** Dokter pemilik praktik di satu cabang WIB, kuota default pengaturan = 9. */
function sessionDoctor(string $branchName = 'Cabang Cempaka', string $timezone = 'Asia/Jakarta'): User
{
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska']);
    $branch = Branch::factory()->create(['name' => $branchName, 'timezone' => $timezone]);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    return $owner;
}

/** Sesi pada praktik pertama pemilik; jam UTC (WIB = UTC+7). */
function ownerSession(User $owner, string $startsAt = '2036-11-10 01:00:00', array $attributes = []): AppointmentSession
{
    $practice = DoctorBranch::query()->where('doctor_id', $owner->doctor->id)->firstOrFail();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => (new DateTimeImmutable($startsAt))->modify('+30 minutes')->format('Y-m-d H:i:s'),
        ...$attributes,
    ]);
}

/**
 * Daftar terdampak D-103: audit `schedules/update_session` dengan `affected_appointment_ids` pada subject sesi
 * (pola fixture SessionChangedTest). Mengembalikan booking terdampak urut ID.
 *
 * @param  list<array{0: string, 1: string, 2: AppointmentStatus}>  $bookings  [nama pasien, nomor referensi, status]
 * @return list<Appointment>
 */
function affectSession(AppointmentSession $session, array $bookings): array
{
    $appointments = array_map(fn (array $booking) => Appointment::factory()->create([
        'patient_id' => Patient::factory()->create(['name' => $booking[0]])->id,
        'appointment_session_id' => $session->id, 'reference_number' => $booking[1], 'status' => $booking[2],
    ]), $bookings);

    Activity::query()->create([
        'log_name' => 'schedules', 'description' => 'update_session', 'subject_type' => $session::class,
        'subject_id' => $session->id, 'properties' => ['affected_appointment_ids' => array_map(fn ($a) => $a->id, $appointments)],
    ]);

    return $appointments;
}

function sessionPage(string $query = '?date='.SESSION_DATE, int $width = 1440): mixed
{
    return visit('/staff/sessions'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

// D-291: rentang "1–10 dari N" di baris bawah tabel sesi.
const SESSION_RANGE = '[data-test="session-table-pagination"] [data-slot="pagination-range"]';

function sessionHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/** Jeda 0,3 dtk agar animasi buka sheet selesai sebelum Select dibuka (pola ScheduleManagementFlowTest). */
function pickSessionOption(mixed $page, string $field, string $label): mixed
{
    return $page->wait(0.3)->click("#{$field}")->click('[role="option"]:has-text("'.$label.'")');
}

it('SCHED-08, D-102, D-288, D-291, D-292: h1, judul, filter berlabel di pemicu, tombol utama, rentang baris bawah, kolom tabel, dan isi baris', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner, attributes: ['capacity' => 5]);
    Appointment::factory()->count(2)->create(['appointment_session_id' => $session->id]);

    sessionPage()
        ->assertTitleContains('Sesi')
        ->assertScript('document.querySelector("main h1").textContent', 'Sesi')
        // D-292: tanggal = tombol popover berisi tanggal ringkas; D-291: label di dalam pemicu ("Dokter: Semua").
        ->assertSeeIn('#filter-date', 'Tanggal: 10 Nov 2036')
        ->assertSeeIn('#filter-doctor', 'Dokter: Semua')
        ->assertAttribute('#filter-doctor', 'aria-label', 'Dokter')
        ->assertSeeIn('#filter-branch', 'Cabang: Semua')
        ->assertAttribute('#filter-branch', 'aria-label', 'Cabang')
        ->assertSeeIn('@add-session-button', 'Buat sesi manual')
        // D-288: teks "1 sesi" dihapus; jumlah tetap terbaca di rentang baris bawah.
        ->assertSeeIn(SESSION_RANGE, '1–1 dari 1')
        ->assertSeeIn(SESSION_TABLE.' thead [aria-label="Urutkan Tanggal"]', 'Tanggal')
        ->assertSeeIn(SESSION_TABLE.' thead', 'Jam')
        ->assertSeeIn(SESSION_TABLE.' thead [aria-label="Urutkan Dokter"]', 'Dokter')
        ->assertSeeIn(SESSION_TABLE.' thead [aria-label="Urutkan Cabang"]', 'Cabang')
        ->assertSeeIn(SESSION_TABLE.' thead', 'Terisi')
        ->assertSeeIn(SESSION_TABLE.' thead', 'Status')
        ->assertSeeIn("@session-{$session->id}", '10 Nov 2036')
        ->assertSeeIn("@session-{$session->id}", '08.00–08.30 WIB')
        ->assertSeeIn("@session-{$session->id}", 'drg. Heidi Mariska')
        ->assertSeeIn("@session-{$session->id}", 'Cabang Cempaka')
        ->assertSeeIn("@session-{$session->id}-filled", '2/5')
        ->assertSeeIn("[data-test=\"session-{$session->id}\"] [data-slot=\"badge\"]", 'Dibuka')
        ->assertAttribute("@edit-session-{$session->id}", 'aria-label', 'Ubah sesi 10 Nov 2036 08.00–08.30 WIB');
});

it('design/07 §3, design/04 §5.2/§7.1, D-288: terisi rata kanan tabular-nums, badge tone per state, urut props, zona cabang', function () {
    $owner = sessionDoctor('Cabang Timur', 'Asia/Makassar');
    $cancelled = ownerSession($owner, '2036-11-10 05:00:00', ['state' => SessionState::Cancelled]);
    $open = ownerSession($owner, '2036-11-10 00:00:00');
    $closed = ownerSession($owner, '2036-11-10 02:00:00', ['state' => SessionState::Closed]);

    $page = sessionPage()
        ->assertSeeIn("@session-{$open->id}", '08.00–08.30 WITA')
        ->assertSeeIn("[data-test=\"session-{$closed->id}\"] [data-slot=\"badge\"]", 'Ditutup')
        ->assertSeeIn("[data-test=\"session-{$cancelled->id}\"] [data-slot=\"badge\"]", 'Dibatalkan')
        ->assertSeeIn(SESSION_RANGE, '1–3 dari 3');

    $badgeClass = fn (AppointmentSession $session) => $page->script("() => document.querySelector('[data-test=\"session-{$session->id}\"] [data-slot=\"badge\"]').className");
    expect($badgeClass($open))->toContain('bg-success-soft')
        ->and($badgeClass($closed))->toContain('bg-muted')
        ->and($badgeClass($cancelled))->toContain('bg-danger-soft')
        ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"session-{$open->id}-filled\"]')).fontVariantNumeric"))->toContain('tabular-nums')
        ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"session-{$open->id}-filled\"]')).textAlign"))->toBe('right')
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="session-table"] tbody tr\')].map((row) => row.dataset.test)'))
        ->toBe(["session-{$open->id}", "session-{$closed->id}", "session-{$cancelled->id}"]);
});

it('D-100, D-102, D-292: tanpa query filter tanggal bawaan hari ini menurut zona klinik (pilihan cepat "Hari ini" aktif)', function () {
    sessionDoctor();

    sessionPage('')
        ->assertSeeIn('#filter-date', 'Tanggal: Hari ini')
        ->click('#filter-date')
        ->assertCount('[data-test="session-filter-date-popover"] button[aria-pressed="true"]', 1)
        ->assertSeeIn('[data-test="session-filter-date-popover"] button[aria-pressed="true"]', 'Hari ini')
        ->assertPresent('[data-test="session-filter-date-popover"] td[data-day="'.now(config('clinic.timezone'))->toDateString().'"][data-selected="true"]');
});

it('SCHED-08, D-102, D-291, D-292: filter tanggal (popover kalender), dokter, dan cabang langsung diterapkan lewat URL', function () {
    $owner = sessionDoctor();
    $second = Branch::factory()->create(['name' => 'Cabang Melati', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $second->id]);
    $first = ownerSession($owner);
    $other = AppointmentSession::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $second->id,
        'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 03:30:00',
    ]);
    $nextDay = ownerSession($owner, '2036-11-11 01:00:00');

    $page = sessionPage()
        ->assertPresent("@session-{$first->id}")
        ->assertPresent("@session-{$other->id}")
        ->assertMissing("@session-{$nextDay->id}");

    pickSessionOption($page, 'filter-branch', 'Cabang Melati');
    $page->assertQueryStringHas('branch_id', (string) $second->id)
        ->assertMissing("@session-{$first->id}")
        ->assertPresent("@session-{$other->id}")
        ->assertSeeIn('#filter-branch', 'Cabang: Cabang Melati');

    pickSessionOption($page, 'filter-doctor', 'drg. Heidi Mariska');
    $page->assertQueryStringHas('doctor_id', (string) $owner->doctor->id)
        ->assertQueryStringHas('branch_id', (string) $second->id);

    $page->click('#filter-date')->click('[data-test="session-filter-date-popover"] td[data-day="2036-11-11"] button')
        ->assertQueryStringHas('date', '2036-11-11')
        ->assertSeeIn('#filter-date', 'Tanggal: 11 Nov 2036')
        ->assertMissing("@session-{$other->id}")
        ->assertSeeIn('@session-empty', 'Belum ada sesi pada tanggal ini.');

    pickSessionOption($page, 'filter-branch', 'Semua cabang');
    $page->assertQueryStringMissing('branch_id')
        ->assertPresent("@session-{$nextDay->id}")
        ->assertNoJavaScriptErrors();
});

it('D-102, D-288: state kosong dan tanpa praktik tombol utama nonaktif dengan keterangan', function () {
    sessionDoctor();

    sessionPage()
        ->assertSeeIn('@session-empty', 'Belum ada sesi pada tanggal ini.')
        ->assertScript('document.querySelectorAll(`'.SESSION_TABLE.' tbody tr`).length', 1)
        ->assertSeeIn(SESSION_RANGE, '0 dari 0');

    $this->actingAs(User::factory()->doctor()->withCurrentConsent()->create());
    sessionPage()
        ->assertAttribute('@add-session-button', 'disabled', '')
        ->assertSeeIn('@no-practice-hint', 'Belum ada praktik aktif yang dapat Anda atur.');
});

it('SCHED-06, D-102: sheet Buat sesi manual berisi label, nilai awal tanggal filter dan kuota default, tanpa field status', function () {
    sessionDoctor();

    sessionPage()
        ->click('@add-session-button')
        ->assertSeeIn('[role="dialog"] h2', 'Buat sesi manual')
        ->assertSeeIn('label[for="doctor_id"]', 'Dokter')
        ->assertSeeIn('#doctor_id', 'drg. Heidi Mariska')
        ->assertSeeIn('label[for="branch_id"]', 'Cabang')
        ->assertSeeIn('#branch_id', 'Cabang Cempaka')
        ->assertSeeIn('label[for="date"]', 'Tanggal')
        ->assertValue('#date', SESSION_DATE)
        ->assertSeeIn('label[for="start_time"]', 'Jam mulai')
        ->assertSeeIn('label[for="end_time"]', 'Jam selesai')
        ->assertSeeIn('label[for="capacity"]', 'Kuota')
        ->assertValue('#capacity', '9')
        ->assertMissing('#state')
        ->assertSeeIn('@save-session-button', 'Simpan')
        ->assertSeeIn('@cancel-session-button', 'Kembali');
});

it('SCHED-06, D-100, D-102, D-292: buat sesi manual menyimpan, toast, dan tetap di tanggal filter', function () {
    $owner = sessionDoctor();

    $page = sessionPage()
        ->click('@add-session-button')
        ->fill('#start_time', '13:00')
        ->fill('#end_time', '13:45')
        ->fill('#capacity', '4')
        ->press('@save-session-button')
        ->assertSee('Sesi manual berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('date', SESSION_DATE)
        ->assertSeeIn('#filter-date', 'Tanggal: 10 Nov 2036');

    $session = AppointmentSession::query()->sole();
    expect($session->doctor_id)->toBe($owner->doctor->id)
        ->and($session->starts_at->toIso8601ZuluString())->toBe('2036-11-10T06:00:00Z')
        ->and($session->ends_at->toIso8601ZuluString())->toBe('2036-11-10T06:45:00Z')
        ->and($session->capacity)->toBe(4)
        ->and($session->state)->toBe(SessionState::Open);

    $page->assertSeeIn("@session-{$session->id}", '13.00–13.45 WIB')
        ->assertSeeIn("@session-{$session->id}-filled", '0/4')
        ->assertNoJavaScriptErrors();
});

it('SCHED-06, SCHED-10, design/04 §2.1: galat buat sesi di bawah field dengan aria dan fokus ke field pertama', function () {
    $owner = sessionDoctor();
    ownerSession($owner); // 08.00–08.30 WIB

    $page = sessionPage()
        ->click('@add-session-button')
        ->fill('#start_time', '10:00')
        ->fill('#end_time', '09:00')
        ->press('@save-session-button')
        ->assertSeeIn('#end_time-error', 'Jam selesai harus setelah jam mulai.')
        ->assertAttribute('#end_time', 'aria-invalid', 'true')
        ->assertAttribute('#end_time', 'aria-describedby', 'end_time-error')
        ->assertScript('document.activeElement.id', 'end_time')
        ->assertPresent('[role="dialog"]');

    $page->fill('#start_time', '08:15')
        ->fill('#end_time', '08:45')
        ->press('@save-session-button')
        ->assertSeeIn('#start_time-error', 'Jam sesi bertumpang tindih dengan sesi lain dokter ini. Silakan pilih jam lain.')
        ->assertScript('document.activeElement.id', 'start_time')
        ->assertNoJavaScriptErrors();

    expect(AppointmentSession::query()->count())->toBe(1);
});

it('SCHED-09, D-100, D-102: sheet Ubah sesi berisi nilai lokal, deskripsi, teks bantu kuota; kuota < pendaftar ditolak di bawah field', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner, attributes: ['capacity' => 5]);
    Appointment::factory()->count(2)->create(['appointment_session_id' => $session->id]);
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::Cancelled]);

    sessionPage()
        ->click("@edit-session-{$session->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Ubah sesi')
        ->assertSeeIn('[role="dialog"]', 'drg. Heidi Mariska · Cabang Cempaka')
        ->assertMissing('#doctor_id')
        ->assertMissing('#branch_id')
        ->assertValue('#date', SESSION_DATE)
        ->assertValue('#start_time', '08:00')
        ->assertValue('#end_time', '08:30')
        ->assertValue('#capacity', '5')
        ->assertSeeIn('#capacity-hint', '2 pendaftar memakai kuota.')
        ->assertSeeIn('label[for="state"]', 'Status')
        ->assertSeeIn('#state', 'Dibuka')
        ->fill('#capacity', '1')
        ->press('@save-session-button')
        ->assertSeeIn('#capacity-error', 'Kuota tidak boleh kurang dari 2 pendaftar yang memakai kuota.')
        ->assertAttribute('#capacity', 'aria-invalid', 'true')
        ->assertAttribute('#capacity', 'aria-describedby', 'capacity-hint capacity-error')
        ->assertScript('document.activeElement.id', 'capacity')
        ->assertPresent('[role="dialog"]');

    expect($session->refresh()->capacity)->toBe(5);
});

it('SCHED-06, D-102: ubah kuota dan status menyimpan, toast, badge baru, tetap di tanggal filter', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner, attributes: ['capacity' => 5]);

    $page = sessionPage()->click("@edit-session-{$session->id}")->fill('#capacity', '7');
    pickSessionOption($page, 'state', 'Ditutup');
    $page->press('@save-session-button')
        ->assertSee('Sesi berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('date', SESSION_DATE)
        ->assertSeeIn("@session-{$session->id}-filled", '0/7')
        ->assertSeeIn("[data-test=\"session-{$session->id}\"] [data-slot=\"badge\"]", 'Ditutup');

    $session->refresh();
    expect($session->capacity)->toBe(7)->and($session->state)->toBe(SessionState::Closed);
});

it('SCHED-12, D-103: pembatalan sesi berpendaftar berhasil tanpa mengubah booking dan menghasilkan notifikasi', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner);
    $appointment = Appointment::factory()->create(['appointment_session_id' => $session->id]);
    $before = $appointment->refresh()->getRawOriginal();

    $page = sessionPage()->click("@edit-session-{$session->id}");
    pickSessionOption($page, 'state', 'Dibatalkan');
    $page->press('@save-session-button')
        ->assertSee('Sesi berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("[data-test=\"session-{$session->id}\"] [data-slot=\"badge\"]", 'Dibatalkan');

    expect($session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and($appointment->refresh()->getRawOriginal())->toBe($before);
    expect($appointment->patient->accountUser->notifications()->sole()->type)->toBe(SessionChanged::class);
});

it('design/07 §5: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Ubah', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner);

    $page = sessionPage()
        ->click("@edit-session-{$session->id}")
        ->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 12; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "edit-session-{$session->id}");
});

it('08-testing §5A: keyboard — fokus terlihat, Enter membuka sheet, Enter di field mengirim, fokus kembali ke pemicu', function () {
    sessionDoctor();

    $page = sessionPage();
    $page->script('() => document.getElementById("filter-date").focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->script('() => document.querySelector(\'[data-test="add-session-button"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@add-session-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true)
        ->fill('#start_time', '15:00')
        ->fill('#end_time', '15:30')
        ->keys('#capacity', ['Enter'])
        ->assertSee('Sesi manual berhasil ditambahkan.');

    expect(AppointmentSession::query()->count())->toBe(1);

    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-session-button');
});

it('NFR-01, design/03 §6, design/04 §1: tanpa scroll horizontal, satu h1, target sentuh sesuai lebar', function () {
    $owner = sessionDoctor('Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak');
    $session = ownerSession($owner);

    $page = visit('/staff/sessions?date='.SESSION_DATE);

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga dialog yang terbuka di lebar sebelumnya tertutup lagi.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Sesi')
            ->assertSeeIn("@session-{$session->id}", '08.00–08.30 WIB');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(sessionHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="add-session-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.getElementById("filter-date").getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.getElementById("filter-doctor").getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"edit-session-{$session->id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");

        $page->click('@add-session-button')->assertPresent('[role="dialog"]');
        expect($page->script(sessionHorizontalScroll()))->toBeFalse("lebar {$width}");
    }
});

it('NFR-01, design/03 §6: di ponsel tabel sesi menjadi daftar tanpa header terlihat', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner);

    $page = sessionPage(width: 390);

    expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute')
        ->and($page->script("() => document.querySelector('[data-test=\"session-{$session->id}\"]').getBoundingClientRect().height"))
        ->toBeGreaterThanOrEqual(64);
});

it('design/03 §2.1, D-102: menu Sesi di grup Praktik, aktif di halamannya, dan membuka halaman', function () {
    sessionDoctor();

    sessionPage()
        ->assertSeeIn(SESSION_SIDEBAR_NAV, 'Sesi')
        ->assertAttribute(SESSION_SIDEBAR_NAV, 'href', '/staff/sessions')
        ->assertAttribute('[data-sidebar="sidebar"] [data-active="true"][data-test^="nav-"]', 'data-test', 'nav-practice-sessions');

    visit('/dashboard')->resize(1440, 900)->refresh()
        // D-262: anak muncul setelah induknya dibuka (lama: langsung diklik).
        ->click('[data-sidebar="sidebar"] [data-test="nav-practice-schedules-toggle"]')
        ->click(SESSION_SIDEBAR_NAV)
        ->assertPathIs('/staff/sessions')
        ->assertNoJavaScriptErrors();
});

it('SCHED-12, D-103, D-104: baris sesi terdampak diberi badge warning "Terdampak" di sel Status; baris lain tanpa badge', function () {
    $owner = sessionDoctor();
    $affected = ownerSession($owner);
    $plain = ownerSession($owner, '2036-11-10 03:00:00');
    affectSession($affected, [['Siti Aminah', 'BK-20361110-0001', AppointmentStatus::Registered]]);
    Appointment::factory()->create(['appointment_session_id' => $plain->id]);

    $page = sessionPage()
        ->assertSeeIn("@session-{$affected->id}-affected", 'Terdampak')
        ->assertSeeIn("[data-test=\"session-{$affected->id}\"] [data-slot=\"badge\"]", 'Dibuka')
        ->assertMissing("@session-{$plain->id}-affected");

    expect($page->script("() => document.querySelector('[data-test=\"session-{$affected->id}-affected\"]').className"))->toContain('bg-warning-soft')
        ->and($page->script("() => document.querySelector('[data-test=\"session-{$affected->id}-affected\"]').closest('td') === document.querySelector('[data-test=\"session-{$affected->id}\"] [data-slot=\"badge\"]').closest('td')"))->toBeTrue()
        ->and($page->script("() => document.querySelectorAll('[data-test=\"session-{$plain->id}\"] [data-slot=\"badge\"]').length"))->toBe(1);
});

it('SCHED-12, D-103, D-104: sheet Ubah sesi menampilkan daftar pendaftar terdampak baca-saja urut ID tanpa tautan/aksi', function () {
    $owner = sessionDoctor();
    $affected = ownerSession($owner);
    $plain = ownerSession($owner, '2036-11-10 03:00:00');
    [$first, $second] = affectSession($affected, [
        ['Siti Aminah', 'BK-20361110-0001', AppointmentStatus::Registered],
        ['Budi Santoso', 'BK-20361110-0002', AppointmentStatus::PendingApproval],
    ]);

    $page = sessionPage()
        ->click("@edit-session-{$affected->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Ubah sesi')
        ->assertSeeIn('[role="dialog"] h3', 'Pendaftar terdampak')
        ->assertSeeIn('@affected-appointments', 'Pendaftaran berikut terdampak perubahan jam, tanggal, atau status sesi ini.')
        ->assertSeeIn("@affected-appointment-{$first->id}", 'Siti Aminah')
        ->assertSeeIn("@affected-appointment-{$first->id}", 'BK-20361110-0001')
        ->assertSeeIn("[data-test=\"affected-appointment-{$first->id}\"] [data-slot=\"badge\"]", 'Terdaftar')
        ->assertSeeIn("@affected-appointment-{$second->id}", 'Budi Santoso')
        ->assertSeeIn("@affected-appointment-{$second->id}", 'BK-20361110-0002')
        ->assertSeeIn("[data-test=\"affected-appointment-{$second->id}\"] [data-slot=\"badge\"]", 'Menunggu Persetujuan')
        // Seksi berada di atas field form (D-104 butir 1).
        ->assertScript('document.querySelector(\'[data-test="affected-appointments"]\').compareDocumentPosition(document.getElementById("date")) & Node.DOCUMENT_POSITION_FOLLOWING', 4);

    $badge = fn (Appointment $a) => $page->script("() => document.querySelector('[data-test=\"affected-appointment-{$a->id}\"] [data-slot=\"badge\"]').className");
    expect($badge($first))->toContain('bg-info-soft')
        ->and($badge($second))->toContain('bg-warning-soft')
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test^="affected-appointment-"]\')].map((row) => row.dataset.test)'))
        ->toBe(["affected-appointment-{$first->id}", "affected-appointment-{$second->id}"])
        ->and($page->script('() => document.querySelectorAll(\'[data-test="affected-appointments"] a, [data-test="affected-appointments"] button, [data-test="affected-appointments"] [tabindex]\').length'))
        ->toBe(0);

    $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]')
        ->click("@edit-session-{$plain->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Ubah sesi')
        ->assertMissing('@affected-appointments')
        ->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->click('@add-session-button')
        ->assertSeeIn('[role="dialog"] h2', 'Buat sesi manual')
        ->assertMissing('@affected-appointments')
        ->assertNoJavaScriptErrors();
});

it('SCHED-12, D-103, D-104: mengubah status sesi berpendaftar lewat sheet memunculkan badge dan daftar terdampak', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner);
    $appointment = Appointment::factory()->create([
        'patient_id' => Patient::factory()->create(['name' => 'Rina Kartika'])->id,
        'appointment_session_id' => $session->id, 'reference_number' => 'BK-20361110-0003',
    ]);

    $page = sessionPage()->assertMissing("@session-{$session->id}-affected")->click("@edit-session-{$session->id}");
    pickSessionOption($page, 'state', 'Ditutup');
    $page->press('@save-session-button')
        ->assertSee('Sesi berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("@session-{$session->id}-affected", 'Terdampak')
        ->refresh()
        ->assertSeeIn("@session-{$session->id}-affected", 'Terdampak')
        ->click("@edit-session-{$session->id}")
        ->assertSeeIn("@affected-appointment-{$appointment->id}", 'Rina Kartika')
        ->assertSeeIn("@affected-appointment-{$appointment->id}", 'BK-20361110-0003')
        ->assertNoJavaScriptErrors();
});

it('08-testing §5A, D-104: keyboard — Enter pada Ubah membuka sheet berisi daftar terdampak, fokus terkurung, Esc kembali ke pemicu', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner);
    [$appointment] = affectSession($session, [['Siti Aminah', 'BK-20361110-0001', AppointmentStatus::Registered]]);

    $page = sessionPage();
    $page->script("() => document.querySelector('[data-test=\"edit-session-{$session->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys("@edit-session-{$session->id}", ['Enter'])
        ->assertSeeIn("@affected-appointment-{$appointment->id}", 'Siti Aminah')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);

    for ($i = 0; $i < 10; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "edit-session-{$session->id}");
});

it('NFR-01, D-104: badge dan daftar terdampak tanpa scroll horizontal di setiap lebar', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner);
    [$appointment] = affectSession($session, [
        ['Nama Pasien Yang Cukup Panjang Sekali Untuk Menguji Tata Letak Daftar', 'BK-20361110-0001', AppointmentStatus::PendingApproval],
    ]);

    $page = visit('/staff/sessions?date='.SESSION_DATE);

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga sheet Ubah sesi dari lebar sebelumnya tertutup; sheet dibuka ulang di tiap lebar.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertVisible("@session-{$session->id}-affected");
        expect($page->script(sessionHorizontalScroll()))->toBeFalse("lebar {$width}");

        $page->click("@edit-session-{$session->id}")
            ->assertVisible("@affected-appointment-{$appointment->id}")
            ->assertSeeIn("[data-test=\"affected-appointment-{$appointment->id}\"] [data-slot=\"badge\"]", 'Menunggu Persetujuan');
        expect($page->script(sessionHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => { const row = document.querySelector('[data-test=\"affected-appointment-{$appointment->id}\"]'); return row.scrollWidth <= row.clientWidth; }"))->toBeTrue("lebar {$width}");
    }
});
