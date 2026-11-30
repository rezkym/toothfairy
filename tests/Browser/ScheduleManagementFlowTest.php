<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\SystemSetting;
use App\Models\User;

/**
 * SCHED-03, SCHED-04, PRD §11.2/§11.3; halaman `staff/schedules/index` (design/06 §4, teks & pola D-91):
 * tab ber-URL design/03 §7, tabel design/04 §7.1 + design/03 §6, daftar baris design/04 §7.2, sheet design/04 §8.2,
 * field design/04 §2.1, alert warning design/06 §4, menu "Jadwal" design/03 §2.1; kontrak D-90 (03-system-design §2.2).
 */
const SCHEDULE_SIDEBAR = '[data-sidebar="sidebar"]';
const SCHEDULE_NAV = '[data-sidebar="sidebar"] [data-test="nav-practice-schedules"]';
const SCHEDULE_TABS = 'main nav[aria-label="Bagian jadwal"]';
const SESSIONS_UNCHANGED = 'Sesi yang sudah punya pendaftar tidak diubah otomatis.';

/** Dokter pemilik praktik di satu cabang (WIB bawaan), kuota default pengaturan = 9. */
function scheduleDoctor(string $branchName = 'Cabang Cempaka', string $timezone = 'Asia/Jakarta'): User
{
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska']);
    $branch = Branch::factory()->create(['name' => $branchName, 'timezone' => $timezone]);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    return $owner;
}

function schedulePage(string $query = '', int $width = 1440): mixed
{
    return visit('/staff/schedules'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function scheduleHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/** Jeda 0,3 dtk agar animasi buka sheet selesai sebelum Select dibuka (pola AssistantInviteFlowTest). */
function pickOption(mixed $page, string $field, string $label): mixed
{
    return $page->wait(0.3)->click("#{$field}")->click('[role="option"]:has-text("'.$label.'")');
}

function ownerSchedule(User $owner, array $attributes = []): PracticeSchedule
{
    $practice = DoctorBranch::query()->where('doctor_id', $owner->doctor->id)->firstOrFail();

    return PracticeSchedule::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id, ...$attributes,
    ]);
}

function ownerException(User $owner, array $attributes = []): ScheduleException
{
    $practice = DoctorBranch::query()->where('doctor_id', $owner->doctor->id)->firstOrFail();

    return ScheduleException::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id, ...$attributes,
    ]);
}

/** D-289: baris pengecualian kini `<tr>` (dulu `<li>` berisi "alasan · cabang · dokter"); isi sel kecuali kolom Aksi, urut kolom. */
function exceptionCells(mixed $page, int $id): array
{
    return $page->script("() => [...document.querySelectorAll('[data-test=\"exception-{$id}\"] td')].slice(0, -1).map((cell) => cell.textContent.trim())");
}

it('SCHED-03, D-91, D-96: h1, judul halaman, tiga tab, tombol utama, dan kolom tabel jadwal rutin', function () {
    $owner = scheduleDoctor();
    $schedule = ownerSchedule($owner, ['day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '12:00', 'session_duration_minutes' => 30, 'default_capacity' => 6]);

    schedulePage()
        ->assertTitleContains('Jadwal')
        ->assertScript('document.querySelector("main h1").textContent', 'Jadwal')
        ->assertSeeIn(SCHEDULE_TABS, 'Jadwal rutin')
        ->assertSeeIn(SCHEDULE_TABS, 'Pengecualian')
        ->assertSeeIn(SCHEDULE_TABS, 'Toleransi keterlambatan')
        ->assertAttribute('@tab-routine', 'aria-current', 'page')
        ->assertAttributeMissing('@tab-exceptions', 'aria-current')
        ->assertSeeIn('@add-schedule-button', 'Tambah jadwal')
        ->assertMissing('@add-exception-button')
        ->assertSeeIn('[data-test="schedule-table"] thead', 'Hari')
        ->assertSeeIn('[data-test="schedule-table"] thead', 'Jam')
        ->assertSeeIn('[data-test="schedule-table"] thead', 'Durasi sesi')
        ->assertSeeIn('[data-test="schedule-table"] thead', 'Cabang')
        ->assertSeeIn('[data-test="schedule-table"] thead', 'Kuota default')
        ->assertSeeIn('[data-test="schedule-table"] thead', 'Status')
        ->assertDontSeeIn('[data-test="schedule-table"] thead', 'Dokter')
        ->assertSeeIn("@schedule-{$schedule->id}", 'Selasa')
        ->assertSeeIn("@schedule-{$schedule->id}", '08.00–12.00 WIB')
        ->assertSeeIn("@schedule-{$schedule->id}", '30 menit')
        ->assertSeeIn("@schedule-{$schedule->id}", 'Cabang Cempaka')
        ->assertSeeIn("@schedule-{$schedule->id}-capacity", '6')
        ->assertSeeIn("[data-test=\"schedule-{$schedule->id}\"] [data-slot=\"badge\"]", 'Aktif')
        ->assertAttribute("@edit-schedule-{$schedule->id}", 'aria-label', 'Ubah jadwal Selasa 08.00–12.00 WIB')
        ->assertDontSee(SESSIONS_UNCHANGED);
});

it('SCHED-03, D-91: jadwal nonaktif berbadge Nonaktif, urut hari lalu jam, zona cabang WITA', function () {
    $owner = scheduleDoctor('Cabang Timur', 'Asia/Makassar');
    $late = ownerSchedule($owner, ['day_of_week' => 1, 'start_time' => '13:00', 'end_time' => '15:00']);
    $sunday = ownerSchedule($owner, ['day_of_week' => 7, 'start_time' => '08:00', 'end_time' => '10:00', 'is_active' => false]);
    $early = ownerSchedule($owner, ['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00']);

    $page = schedulePage()
        ->assertSeeIn("@schedule-{$sunday->id}", 'Minggu')
        ->assertSeeIn("[data-test=\"schedule-{$sunday->id}\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertSeeIn("@schedule-{$late->id}", '13.00–15.00 WITA');

    expect($page->script('() => [...document.querySelectorAll(\'[data-test="schedule-table"] tbody tr\')].map((row) => row.dataset.test)'))
        ->toBe(["schedule-{$early->id}", "schedule-{$late->id}", "schedule-{$sunday->id}"]);
});

it('SCHED-03, D-91, D-289: kolom Dokter tampil bila ada lebih dari satu dokter dalam pilihan', function () {
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka']);
    $first = User::factory()->doctor()->create();
    $second = User::factory()->doctor()->create();
    $first->doctor->update(['display_name' => 'drg. Pertama']);
    $second->doctor->update(['display_name' => 'drg. Kedua']);
    DoctorBranch::factory()->create(['doctor_id' => $first->doctor->id, 'branch_id' => $branch->id]);
    DoctorBranch::factory()->create(['doctor_id' => $second->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($first->doctor, $branch)->withCurrentConsent()->create();
    DoctorAssistantAssignment::factory()->create([
        'assistant_user_id' => $assistant->id, 'doctor_id' => $second->doctor->id, 'branch_id' => $branch->id,
        'status' => AssignmentStatus::Active,
    ]);
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $second->doctor->id, 'branch_id' => $branch->id]);
    $exception = ScheduleException::factory()->create(['doctor_id' => $second->doctor->id, 'branch_id' => $branch->id, 'date' => '2036-11-10']);
    $this->actingAs($assistant);

    $page = schedulePage()
        ->assertSeeIn('[data-test="schedule-table"] thead', 'Dokter')
        ->assertSeeIn("@schedule-{$schedule->id}", 'drg. Kedua')
        ->click('@tab-exceptions')
        ->assertSeeIn('[data-test="exception-table"] thead', 'Dokter')
        ->assertSeeIn("@exception-{$exception->id}", 'drg. Kedua');
    // D-289: alasan, cabang, dan dokter kini sel terpisah (dulu satu baris "Tanpa alasan · Cabang Cempaka · drg. Kedua").
    expect(exceptionCells($page, $exception->id))->toBe(['Senin, 10 November 2036', 'Tanpa alasan', 'Cabang Cempaka', 'drg. Kedua']);
});

it('SCHED-03, D-91, D-273, D-289: state kosong jadwal rutin dan pengecualian', function () {
    scheduleDoctor();

    schedulePage()
        ->assertSeeIn('@schedule-empty', 'Belum ada jadwal rutin. Tambah jadwal agar pasien dapat mendaftar.')
        ->assertPresent('[data-test="schedule-table"] tbody tr [data-test="schedule-empty"]')
        ->assertScript('() => document.querySelectorAll(\'[data-test="schedule-table"] tbody tr\').length', 1);

    schedulePage('?tab=exceptions')
        ->assertSeeIn('@exception-empty', 'Belum ada pengecualian jadwal.')
        // D-289 (j1): `exception-list` (daftar `<li>`) → `exception-table`; kosong = satu baris kalimat di dalam tabel.
        ->assertPresent('[data-test="exception-table"] tbody tr [data-test="exception-empty"]')
        ->assertScript('() => document.querySelectorAll(\'[data-test="exception-table"] tbody tr\').length', 1);
});

it('SCHED-03, D-91: tanpa praktik yang dapat diatur, tombol utama nonaktif dengan keterangan', function () {
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $this->actingAs(User::factory()->doctor()->withCurrentConsent()->create());

    schedulePage()
        ->assertAttribute('@add-schedule-button', 'disabled', '')
        ->assertSeeIn('@no-practice-hint', 'Belum ada praktik aktif yang dapat Anda atur.');
});

it('SCHED-04, D-91, design/03 §7, D-289: tab Pengecualian ber-URL, tabel tanggal + alasan, tombol utama berganti, Kembali browser memulihkan tab', function () {
    $owner = scheduleDoctor();
    $later = ownerException($owner, ['date' => '2036-12-01', 'reason' => null]);
    $sooner = ownerException($owner, ['date' => '2036-11-10', 'reason' => 'Cuti tahunan']);

    $page = schedulePage()
        ->click('@tab-exceptions')
        ->assertQueryStringHas('tab', 'exceptions')
        ->assertAttribute('@tab-exceptions', 'aria-current', 'page')
        ->assertSeeIn('@add-exception-button', 'Tambah pengecualian')
        ->assertMissing('@add-schedule-button')
        ->assertMissing('@schedule-table')
        ->assertAttribute("@edit-exception-{$sooner->id}", 'aria-label', 'Ubah pengecualian Senin, 10 November 2036');

    // D-289: sel terpisah (dulu "Cuti tahunan · Cabang Cempaka" dalam satu `<li>`), baris `<tr>` di `exception-table`.
    expect(exceptionCells($page, $sooner->id))->toBe(['Senin, 10 November 2036', 'Cuti tahunan', 'Cabang Cempaka'])
        ->and(exceptionCells($page, $later->id))->toBe(['Senin, 1 Desember 2036', 'Tanpa alasan', 'Cabang Cempaka'])
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="exception-table"] tbody tr\')].map((row) => row.dataset.test)'))
        ->toBe(["exception-{$sooner->id}", "exception-{$later->id}"]);

    $page->back()
        ->assertAttribute('@tab-routine', 'aria-current', 'page')
        ->assertPresent('@schedule-table')
        ->assertNoJavaScriptErrors();

    schedulePage('?tab=tidak-dikenal')->assertAttribute('@tab-routine', 'aria-current', 'page');
});

it('SCHED-03, D-91: sheet Tambah jadwal berisi label field, kuota default dari pengaturan, tanpa alert dan tanpa Aktif', function () {
    scheduleDoctor();

    schedulePage()
        ->click('@add-schedule-button')
        ->assertSeeIn('[role="dialog"]', 'Tambah jadwal')
        ->assertSeeIn('label[for="doctor_id"]', 'Dokter')
        ->assertSeeIn('#doctor_id', 'drg. Heidi Mariska')
        ->assertSeeIn('label[for="branch_id"]', 'Cabang')
        ->assertSeeIn('#branch_id', 'Cabang Cempaka')
        ->assertSeeIn('label[for="day_of_week"]', 'Hari')
        ->assertSeeIn('label[for="start_time"]', 'Jam mulai')
        ->assertSeeIn('label[for="end_time"]', 'Jam selesai')
        ->assertSeeIn('label[for="session_duration_minutes"]', 'Durasi sesi (menit)')
        ->assertSeeIn('label[for="default_capacity"]', 'Kuota default')
        ->assertValue('#default_capacity', '9')
        ->assertMissing('#is_active')
        ->assertDontSeeIn('[role="dialog"]', SESSIONS_UNCHANGED)
        ->assertSeeIn('@save-schedule-button', 'Simpan')
        ->assertSeeIn('@cancel-schedule-button', 'Kembali');
});

it('SCHED-03, D-90, D-91: tambah jadwal menyimpan, menampilkan toast, dan baris baru', function () {
    $owner = scheduleDoctor();

    $page = schedulePage()->click('@add-schedule-button');
    pickOption($page, 'day_of_week', 'Rabu');
    $page->fill('#start_time', '09:00')
        ->fill('#end_time', '11:30')
        ->fill('#session_duration_minutes', '20')
        ->press('@save-schedule-button')
        ->assertSee('Jadwal rutin berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $schedule = PracticeSchedule::query()->sole();
    expect($schedule->doctor_id)->toBe($owner->doctor->id)
        ->and($schedule->day_of_week)->toBe(3)
        ->and(substr($schedule->start_time, 0, 5))->toBe('09:00')
        ->and(substr($schedule->end_time, 0, 5))->toBe('11:30')
        ->and($schedule->session_duration_minutes)->toBe(20)
        ->and($schedule->default_capacity)->toBe(9)
        ->and($schedule->is_active)->toBeTrue();

    $page->assertSeeIn("@schedule-{$schedule->id}", 'Rabu')
        ->assertSeeIn("@schedule-{$schedule->id}", '09.00–11.30 WIB')
        ->assertDontSee('Belum ada jadwal rutin.');
});

it('SCHED-03, design/04 §2.1: galat tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
    scheduleDoctor();

    schedulePage()
        ->click('@add-schedule-button')
        ->fill('#start_time', '09:00')
        ->fill('#end_time', '11:00')
        ->fill('#session_duration_minutes', '30')
        ->press('@save-schedule-button')
        ->assertSeeIn('#day_of_week-error', 'Hari wajib diisi.')
        ->assertAttribute('#day_of_week', 'aria-invalid', 'true')
        ->assertAttribute('#day_of_week', 'aria-describedby', 'day_of_week-error')
        ->assertScript('document.activeElement.id', 'day_of_week')
        ->assertPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(PracticeSchedule::query()->count())->toBe(0);
});

it('SCHED-03, SCHED-13, D-91: sheet Ubah jadwal berisi nilai saat ini, alert warning, dokter/cabang sebagai deskripsi, dan menonaktifkan', function () {
    $owner = scheduleDoctor();
    $schedule = ownerSchedule($owner, ['day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '12:00', 'session_duration_minutes' => 30, 'default_capacity' => 6]);

    $page = schedulePage()
        ->click("@edit-schedule-{$schedule->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Ubah jadwal')
        ->assertSeeIn('[role="dialog"]', 'drg. Heidi Mariska · Cabang Cempaka')
        ->assertMissing('#doctor_id')
        ->assertMissing('#branch_id')
        ->assertSeeIn('[role="dialog"] [data-test="sessions-unchanged-alert"]', SESSIONS_UNCHANGED)
        ->assertSeeIn('#day_of_week', 'Selasa')
        ->assertValue('#start_time', '08:00')
        ->assertValue('#end_time', '12:00')
        ->assertValue('#session_duration_minutes', '30')
        ->assertValue('#default_capacity', '6')
        ->assertSeeIn('label[for="is_active"]', 'Aktif')
        ->assertAttribute('#is_active', 'aria-checked', 'true')
        ->fill('#default_capacity', '7')
        ->click('#is_active')
        ->press('@save-schedule-button')
        ->assertSee('Jadwal rutin berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("[data-test=\"schedule-{$schedule->id}\"] [data-slot=\"badge\"]", 'Nonaktif')
        ->assertSeeIn("@schedule-{$schedule->id}-capacity", '7');

    $schedule->refresh();
    expect($schedule->default_capacity)->toBe(7)->and($schedule->is_active)->toBeFalse();
});

it('SCHED-04, D-91, D-289: tambah pengecualian dengan alert warning, toast, dan baris baru', function () {
    $owner = scheduleDoctor();

    $page = schedulePage('?tab=exceptions')
        ->click('@add-exception-button')
        ->assertSeeIn('[role="dialog"] h2', 'Tambah pengecualian')
        ->assertSeeIn('[role="dialog"] [data-test="sessions-unchanged-alert"]', SESSIONS_UNCHANGED)
        ->assertSeeIn('label[for="doctor_id"]', 'Dokter')
        ->assertSeeIn('label[for="branch_id"]', 'Cabang')
        ->assertSeeIn('label[for="date"]', 'Tanggal')
        ->assertSeeIn('label[for="reason"]', 'Alasan (opsional)')
        ->fill('#date', '2036-11-11')
        ->fill('#reason', 'Seminar')
        ->press('@save-exception-button')
        ->assertSee('Pengecualian jadwal berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertQueryStringHas('tab', 'exceptions');

    $exception = ScheduleException::query()->sole();
    expect($exception->doctor_id)->toBe($owner->doctor->id)
        ->and($exception->date->toDateString())->toBe('2036-11-11')
        ->and($exception->reason)->toBe('Seminar');

    // D-289: baris `<tr>` dengan sel terpisah (dulu "Seminar · Cabang Cempaka").
    $page->assertSeeIn("@exception-{$exception->id}", 'Selasa, 11 November 2036');
    expect(exceptionCells($page, $exception->id))->toBe(['Selasa, 11 November 2036', 'Seminar', 'Cabang Cempaka']);
});

it('SCHED-04, D-90, D-91: tanggal pengecualian ganda ditolak dengan galat di bawah field', function () {
    $owner = scheduleDoctor();
    ownerException($owner, ['date' => '2036-11-11']);

    schedulePage('?tab=exceptions')
        ->click('@add-exception-button')
        ->fill('#date', '2036-11-11')
        ->press('@save-exception-button')
        ->assertSeeIn('#date-error', 'Tanggal sudah dipakai.')
        ->assertAttribute('#date', 'aria-invalid', 'true')
        ->assertScript('document.activeElement.id', 'date')
        ->assertPresent('[role="dialog"]');

    expect(ScheduleException::query()->count())->toBe(1);
});

it('SCHED-04, D-91, D-289: ubah pengecualian berisi nilai saat ini, alert, lalu menyimpan alasan baru', function () {
    $owner = scheduleDoctor();
    $exception = ownerException($owner, ['date' => '2036-11-10', 'reason' => 'Cuti']);

    $page = schedulePage('?tab=exceptions')
        ->click("@edit-exception-{$exception->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Ubah pengecualian')
        ->assertSeeIn('[role="dialog"]', 'drg. Heidi Mariska · Cabang Cempaka')
        ->assertMissing('#doctor_id')
        ->assertSeeIn('[role="dialog"] [data-test="sessions-unchanged-alert"]', SESSIONS_UNCHANGED)
        ->assertValue('#date', '2036-11-10')
        ->assertValue('#reason', 'Cuti')
        ->fill('#reason', 'Cuti bersama')
        ->press('@save-exception-button')
        ->assertSee('Pengecualian jadwal berhasil diperbarui.')
        ->assertSeeIn("@exception-{$exception->id}", 'Cuti bersama');

    // D-289: sel terpisah (dulu "Cuti bersama · Cabang Cempaka").
    expect(exceptionCells($page, $exception->id))->toBe(['Senin, 10 November 2036', 'Cuti bersama', 'Cabang Cempaka'])
        ->and($exception->refresh()->reason)->toBe('Cuti bersama');
});

it('design/07 §5: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Ubah', function () {
    $owner = scheduleDoctor();
    $schedule = ownerSchedule($owner);

    $page = schedulePage()
        ->click("@edit-schedule-{$schedule->id}")
        ->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 12; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "edit-schedule-{$schedule->id}");
});

it('08-testing §5A: keyboard — Enter pada tab pindah tab, Enter pada tombol utama membuka sheet, Enter di field mengirim, fokus kembali ke pemicu', function () {
    scheduleDoctor();

    $page = schedulePage();
    $page->script('() => document.querySelector(\'[data-test="tab-exceptions"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@tab-exceptions', ['Enter'])
        ->assertQueryStringHas('tab', 'exceptions')
        ->assertPresent('@add-exception-button');

    $page->script('() => document.querySelector(\'[data-test="add-exception-button"]\').focus()');
    $page->keys('@add-exception-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true)
        ->fill('#date', '2036-11-12')
        ->keys('#reason', ['Enter'])
        ->assertSee('Pengecualian jadwal berhasil ditambahkan.');

    expect(ScheduleException::query()->count())->toBe(1);

    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-exception-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §6/§7, design/04 §1: tanpa scroll horizontal, satu h1, target sentuh sesuai lebar', function () {
    $owner = scheduleDoctor('Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak');
    $schedule = ownerSchedule($owner, ['day_of_week' => 3, 'start_time' => '08:00', 'end_time' => '12:00']);
    $exception = ownerException($owner, ['date' => '2036-11-10', 'reason' => 'Alasan yang cukup panjang untuk menguji pembungkusan baris di layar kecil']);

    $page = visit('/staff/schedules');
    $exceptions = visit('/staff/schedules?tab=exceptions');

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga dialog yang terbuka di lebar sebelumnya tertutup lagi.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Jadwal')
            ->assertSeeIn("@schedule-{$schedule->id}", 'Rabu')
            ->assertSeeIn("@schedule-{$schedule->id}", '08.00–12.00 WIB');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(scheduleHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="add-schedule-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="tab-routine"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual(40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"edit-schedule-{$schedule->id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");

        $page->click('@add-schedule-button')->assertPresent('[role="dialog"]');
        expect($page->script(scheduleHorizontalScroll()))->toBeFalse("lebar {$width}");

        $exceptions->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@exception-{$exception->id}", 'Senin, 10 November 2036');
        expect($exceptions->script(scheduleHorizontalScroll()))->toBeFalse("lebar {$width}");
    }
});

it('NFR-01, design/03 §6: di ponsel tabel jadwal menjadi daftar tanpa header terlihat', function () {
    $owner = scheduleDoctor();
    $schedule = ownerSchedule($owner);

    $page = schedulePage('', 390);

    expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute')
        ->and($page->script("() => document.querySelector('[data-test=\"schedule-{$schedule->id}\"]').getBoundingClientRect().height"))
        ->toBeGreaterThanOrEqual(64);
});

it('design/03 §2.1, D-91: dokter melihat grup Praktik berisi Jadwal, aktif di halamannya, dan menu membuka halaman', function () {
    scheduleDoctor();

    schedulePage()
        ->assertSeeIn(SCHEDULE_SIDEBAR, 'Praktik')
        ->assertSeeIn(SCHEDULE_NAV, 'Jadwal')
        ->assertAttribute(SCHEDULE_NAV, 'href', '/staff/schedules')
        ->assertAttribute('[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-practice-schedules');

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click(SCHEDULE_NAV)
        ->assertPathIs('/staff/schedules')
        ->assertNoJavaScriptErrors();
});

it('design/03 §2.1, D-91: menu Jadwal hanya untuk doctor/assistant dengan izin schedules.manage', function (string $role, bool $visible) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }
    $this->actingAs($user);

    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();

    if ($visible) {
        $page->assertSeeIn(SCHEDULE_NAV, 'Jadwal')->assertSeeIn(SCHEDULE_SIDEBAR, 'Praktik');
    } else {
        $page->assertMissing(SCHEDULE_NAV)->assertMissing('[data-test="nav-practice-sessions"]');
        // Superadmin berizin reports.view melihat Praktik berisi hanya Laporan (D-209 f, D-210).
        if ($role !== 'superadmin') {
            $page->assertDontSeeIn(SCHEDULE_SIDEBAR, 'Praktik');
        }
    }
})->with([
    'pasien' => ['patient', false],
    'admin' => ['admin', false],
    'superadmin' => ['superadmin', false],
    'asisten' => ['assistant', true],
    'dokter' => ['doctor', true],
]);

/** Audit toleransi terakhir (D-95): actor opsional, waktu UTC tetap agar tampilan zona klinik pasti. */
function lateToleranceAudit(User $owner, ?User $actor, string $at = '2036-11-15 12:00:00'): void
{
    $audit = activity('doctor-settings')->performedOn($owner->doctor)->causedBy($actor)->log('update_late_tolerance');
    // causedBy(null) memakai pengguna yang sedang login; pelaku null harus dikosongkan eksplisit (pola D-95).
    $audit->update(['created_at' => $at, ...($actor === null ? ['causer_type' => null, 'causer_id' => null] : [])]);
}

/** Kunci `data-test` blok toleransi per dokter (D-96). */
function toleranceBlock(User $owner, string $suffix = ''): string
{
    return "late-tolerance-{$owner->doctor->id}{$suffix}";
}

it('SCHED-14, D-96, design/03 §7: tab Toleransi keterlambatan ber-URL, tanpa tombol utama, Kembali browser memulihkan tab', function () {
    $owner = scheduleDoctor();

    $page = schedulePage()
        ->assertAttribute('@tab-late-tolerance', 'href', '/staff/schedules?tab=late-tolerance')
        ->click('@tab-late-tolerance')
        ->assertQueryStringHas('tab', 'late-tolerance')
        ->assertAttribute('@tab-late-tolerance', 'aria-current', 'page')
        ->assertAttributeMissing('@tab-routine', 'aria-current')
        ->assertMissing('@add-schedule-button')
        ->assertMissing('@add-exception-button')
        ->assertMissing('@schedule-table')
        ->assertSeeIn('@'.toleranceBlock($owner), 'drg. Heidi Mariska')
        ->assertNoJavaScriptErrors();

    $page->back()
        ->assertAttribute('@tab-routine', 'aria-current', 'page')
        ->assertPresent('@add-schedule-button')
        ->assertNoJavaScriptErrors();

    schedulePage('?tab=late-tolerance')->assertAttribute('@tab-late-tolerance', 'aria-current', 'page');
});

it('SCHED-14, R-03, D-96: nilai aktif tampil di teks dan field; belum diatur tampil "Belum diatur" dengan field kosong', function (?int $minutes, string $text, string $value) {
    $owner = scheduleDoctor();
    $owner->doctor->update(['late_after_minutes' => $minutes]);

    schedulePage('?tab=late-tolerance')
        ->assertSeeIn('@'.toleranceBlock($owner, '-current'), $text)
        ->assertSeeIn('label[for="late_after_minutes_'.$owner->doctor->id.'"]', 'Toleransi keterlambatan (menit)')
        ->assertValue('#late_after_minutes_'.$owner->doctor->id, $value)
        ->assertSeeIn('@save-'.toleranceBlock($owner), 'Simpan');
})->with([
    'nilai 20' => [20, 'Toleransi saat ini: 20 menit', '20'],
    'belum diatur' => [null, 'Toleransi saat ini: Belum diatur', ''],
]);

it('SCHED-14, D-96: dengan lebih dari satu dokter tiap dokter punya blok sendiri berisi nilainya', function () {
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka']);
    $first = User::factory()->doctor()->create();
    $second = User::factory()->doctor()->create();
    $first->doctor->update(['display_name' => 'drg. Pertama', 'late_after_minutes' => 10]);
    $second->doctor->update(['display_name' => 'drg. Kedua', 'late_after_minutes' => null]);
    DoctorBranch::factory()->create(['doctor_id' => $first->doctor->id, 'branch_id' => $branch->id]);
    DoctorBranch::factory()->create(['doctor_id' => $second->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($first->doctor, $branch)->withCurrentConsent()->create();
    DoctorAssistantAssignment::factory()->create([
        'assistant_user_id' => $assistant->id, 'doctor_id' => $second->doctor->id, 'branch_id' => $branch->id,
        'status' => AssignmentStatus::Active,
    ]);
    $this->actingAs($assistant);

    $page = schedulePage('?tab=late-tolerance')
        ->assertSeeIn("@late-tolerance-{$first->doctor->id}", 'drg. Pertama')
        ->assertSeeIn("@late-tolerance-{$first->doctor->id}-current", 'Toleransi saat ini: 10 menit')
        ->assertSeeIn("@late-tolerance-{$second->doctor->id}", 'drg. Kedua')
        ->assertSeeIn("@late-tolerance-{$second->doctor->id}-current", 'Toleransi saat ini: Belum diatur');

    expect($page->script('() => [...document.querySelectorAll(\'[data-test^="late-tolerance-"][data-test$="-current"]\')].length'))->toBe(2);
});

it('SCHED-14, R-03, D-96: pengubah terakhir tampil dengan nama akun dan waktu zona klinik', function () {
    $owner = scheduleDoctor();
    lateToleranceAudit($owner, User::factory()->create(['name' => 'Siti Asisten']));

    schedulePage('?tab=late-tolerance')
        ->assertSeeIn('@'.toleranceBlock($owner, '-last-change'), 'Terakhir diubah oleh Siti Asisten pada 15 Nov 2036, 19.00 WIB');
});

it('SCHED-14, R-03, D-96: nama pengubah null tetap menampilkan waktu tanpa nama', function () {
    $owner = scheduleDoctor();
    lateToleranceAudit($owner, null);

    schedulePage('?tab=late-tolerance')
        ->assertSeeIn('@'.toleranceBlock($owner, '-last-change'), 'Terakhir diubah pada 15 Nov 2036, 19.00 WIB')
        ->assertDontSeeIn('@'.toleranceBlock($owner, '-last-change'), 'oleh');
});

it('SCHED-14, R-03, D-96: tanpa riwayat perubahan baris pengubah terakhir tidak tampil', function () {
    $owner = scheduleDoctor();
    $owner->doctor->update(['late_after_minutes' => 15]);

    schedulePage('?tab=late-tolerance')
        ->assertSeeIn('@'.toleranceBlock($owner, '-current'), 'Toleransi saat ini: 15 menit')
        ->assertMissing('@'.toleranceBlock($owner, '-last-change'))
        ->assertDontSee('Terakhir diubah');
});

it('SCHED-14, D-85, D-96: simpan toleransi baru menampilkan toast, nilai aktif, pengubah terakhir, dan tetap di tab', function () {
    $owner = scheduleDoctor();
    $owner->doctor->update(['late_after_minutes' => 10]);
    $owner->update(['name' => 'dr. Pemilik Praktik']);
    $field = '#late_after_minutes_'.$owner->doctor->id;

    schedulePage('?tab=late-tolerance')
        ->fill($field, '25')
        ->press('@save-'.toleranceBlock($owner))
        ->assertSee('Toleransi keterlambatan berhasil diperbarui.')
        ->assertQueryStringHas('tab', 'late-tolerance')
        ->assertSeeIn('@'.toleranceBlock($owner, '-current'), 'Toleransi saat ini: 25 menit')
        ->assertValue($field, '25')
        ->assertSeeIn('@'.toleranceBlock($owner, '-last-change'), 'Terakhir diubah oleh dr. Pemilik Praktik pada')
        ->assertNoJavaScriptErrors();

    expect($owner->doctor->refresh()->late_after_minutes)->toBe(25);
});

it('SCHED-14, design/04 §2.1, D-96: galat 422 tampil di bawah field dengan aria-describedby dan fokus ke field', function () {
    $owner = scheduleDoctor();
    $owner->doctor->update(['late_after_minutes' => 10]);
    $field = 'late_after_minutes_'.$owner->doctor->id;

    schedulePage('?tab=late-tolerance')
        ->fill('#'.$field, '')
        ->press('@save-'.toleranceBlock($owner))
        ->assertSeeIn("#{$field}-error", 'Toleransi keterlambatan wajib diisi.')
        ->assertAttribute("#{$field}", 'aria-invalid', 'true')
        ->assertAttribute("#{$field}", 'aria-describedby', "{$field}-error")
        ->assertScript('document.activeElement.id', $field)
        ->assertDontSee('berhasil diperbarui')
        ->assertNoJavaScriptErrors();

    expect($owner->doctor->refresh()->late_after_minutes)->toBe(10);
});

it('08-testing §5A, design/07 §5, D-96: keyboard — Enter pada tab membuka tab, Enter di field mengirim, fokus terlihat', function () {
    $owner = scheduleDoctor();
    $owner->doctor->update(['late_after_minutes' => 10]);
    $field = '#late_after_minutes_'.$owner->doctor->id;

    $page = schedulePage();
    $page->script('() => document.querySelector(\'[data-test="tab-late-tolerance"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@tab-late-tolerance', ['Enter'])
        ->assertQueryStringHas('tab', 'late-tolerance')
        ->assertPresent($field);

    $page->script('() => document.querySelector(\'#late_after_minutes_'.$owner->doctor->id.'\').focus()');
    $page->fill($field, '40')->keys($field, ['Enter'])
        ->assertSee('Toleransi keterlambatan berhasil diperbarui.');

    expect($owner->doctor->refresh()->late_after_minutes)->toBe(40);

    $page->script('() => document.querySelector(\'[data-test="save-late-tolerance-'.$owner->doctor->id.'"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-96: tanpa praktik yang dapat diatur tab menampilkan keterangan dan tanpa form', function () {
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $this->actingAs(User::factory()->doctor()->withCurrentConsent()->create());

    schedulePage('?tab=late-tolerance')
        ->assertSeeIn('@no-practice-hint', 'Belum ada praktik aktif yang dapat Anda atur.')
        ->assertMissing('input[name="late_after_minutes"]');
});

it('NFR-01, design/03 §7, design/04 §1: tab Toleransi tanpa scroll horizontal, satu h1, target sentuh sesuai lebar', function () {
    $owner = scheduleDoctor('Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak');
    $owner->doctor->update(['display_name' => 'drg. Nama Dokter Yang Cukup Panjang Sekali Untuk Menguji Tata Letak Layar Kecil', 'late_after_minutes' => 15]);
    lateToleranceAudit($owner, User::factory()->create(['name' => 'Nama Pengubah Yang Cukup Panjang Sekali Untuk Menguji Pembungkusan']));
    $id = $owner->doctor->id;

    $page = visit('/staff/schedules?tab=late-tolerance');

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga isi field dan galat dari lebar sebelumnya hilang (galat form hanya flash satu permintaan).
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@late-tolerance-{$id}-last-change", 'Terakhir diubah oleh Nama Pengubah');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(scheduleHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('#late_after_minutes_{$id}').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"save-late-tolerance-{$id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="tab-late-tolerance"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual(40, "lebar {$width}");

        $page->fill("#late_after_minutes_{$id}", '')->press("@save-late-tolerance-{$id}")
            ->assertPresent("#late_after_minutes_{$id}-error");
        expect($page->script(scheduleHorizontalScroll()))->toBeFalse("lebar {$width}");
    }
});
