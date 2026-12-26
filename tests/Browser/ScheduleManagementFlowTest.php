<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;

require_once __DIR__.'/ExpandableTextHelpers.php';

require_once __DIR__.'/DateFieldHelpers.php';

/**
 * SCHED-03, SCHED-04, domains/03-schedule-sessions/ui.md §1; halaman `staff/schedules/index` (domains/03-schedule-sessions/ui.md §2, teks & pola D-91):
 * tab ber-URL design/03-layout-navigation-tab.md §Tab ber-URL, tabel design/04-components/03-tables-lists.md §Tabel dan bingkai gulir + design/03-layout-navigation.md §6, daftar baris design/04-components/03-tables-lists.md §Daftar baris dan ringkasan, sheet design/04-components/05-overlays-feedback.md §2,
 * field design/04-components/01-buttons-forms.md §3, alert warning domains/03-schedule-sessions/ui.md §4, menu "Jadwal" design/03-layout-navigation-sidebar.md §2.1; kontrak D-90 (domains/03-schedule-sessions/backend.md §1, §5).
 */
const SCHEDULE_TABS = 'main nav[aria-label="Bagian jadwal"]';

/** Dokter pemilik praktik di satu cabang (WIB bawaan), kuota awal cabang = 9; toleransi bawaan 15 (PK-24, D-648: kosong = form Tambah jadwal memintanya). */
function scheduleDoctor(string $branchName = 'Cabang Cempaka', string $timezone = 'Asia/Jakarta', ?int $lateAfterMinutes = 15): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => $lateAfterMinutes]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => $branchName, 'timezone' => $timezone]);
    BranchSessionQuota::factory()->create(['branch_id' => $branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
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

/** Dialog/sheet terbuka (`data-state="open"`) dan semua animasinya selesai — syarat sebelum membuka Select di dalamnya (D-111 butir 6: ganti `->wait()` tetap). */
const SCHEDULE_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

function pickOption(mixed $page, string $field, string $label): mixed
{
    return $page->assertPresent('[role="dialog"]')->assertScript(SCHEDULE_SHEET_SETTLED)->click("#{$field}")->click('[role="option"]:has-text("'.$label.'")');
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

it('SCHED-03, D-91, D-289: kolom Dokter tampil bila ada lebih dari satu dokter dalam pilihan', function () {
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

it('SCHED-04, SCHED-14, D-91, D-96, design/03-layout-navigation-tab.md §Tab ber-URL, D-289: tab Pengecualian dan tab Toleransi ber-URL, tombol utama berganti, Kembali browser memulihkan tab', function () {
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

    // SCHED-14, D-96 (digabung dari tes tab Toleransi, D-402): tab Toleransi ber-URL, tanpa tombol utama, Kembali memulihkan tab.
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

it('SCHED-10, PK-10, D-516, D-531, D-649, D-650: tambah jadwal yang beririsan dengan tugas asisten di cabang lain tetap tersimpan dan memberi satu toast peringatan tanpa nama dokter dan cabang lain', function () {
    $owner = scheduleDoctor();
    $practice = DoctorBranch::query()->where('doctor_id', $owner->doctor->id)->firstOrFail();
    $budiBranch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Lawan', 'timezone' => 'Asia/Jakarta']);
    $budi = User::factory()->doctor()->withCurrentConsent()->create()->doctor;
    $budi->update(['display_name' => 'drg. Budi Lawan', 'late_after_minutes' => 15]);
    DoctorBranch::factory()->create(['doctor_id' => $budi->id, 'branch_id' => $budiBranch->id]);
    PracticeSchedule::factory()->create(['doctor_id' => $budi->id, 'branch_id' => $budiBranch->id, 'day_of_week' => 3, 'start_time' => '10:00:00', 'end_time' => '13:00:00', 'session_duration_minutes' => 60]);
    $rina = User::factory()->withCurrentConsent()->create(['name' => 'Rina Lawan']);
    foreach ([[$owner->doctor->id, $practice->branch_id], [$budi->id, $budiBranch->id]] as [$doctorId, $branchId]) {
        DoctorAssistantAssignment::factory()->create(['doctor_id' => $doctorId, 'branch_id' => $branchId, 'assistant_user_id' => $rina->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }

    $page = schedulePage()->click('@add-schedule-button');
    pickOption($page, 'day_of_week', 'Rabu');
    $page->fill('#start_time', '09:00')
        ->fill('#end_time', '12:00')
        ->fill('#session_duration_minutes', '60')
        ->press('@save-schedule-button')
        ->assertSee('Jadwal rutin berhasil ditambahkan.')
        ->assertSee('Asisten Rina Lawan juga bertugas di cabang lain pada jam ini.')
        ->assertAttribute('[data-sonner-toast]', 'data-type', 'warning')
        ->assertDontSee('drg. Budi Lawan')
        ->assertDontSee('Cabang Lawan')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(PracticeSchedule::query()->where('doctor_id', $owner->doctor->id)->where('day_of_week', 3)->exists())->toBeTrue();
});

it('SCHED-03, design/04-components/01-buttons-forms.md §5: galat tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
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

it('SCHED-03, SCHED-13, D-91: ubah jadwal (kuota dan menonaktifkan lewat kotak Aktif) menyimpan, menampilkan toast, dan memperbarui baris', function () {
    $owner = scheduleDoctor();
    $schedule = ownerSchedule($owner, ['day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '12:00', 'session_duration_minutes' => 30, 'default_capacity' => 6]);

    $page = schedulePage()
        ->click("@edit-schedule-{$schedule->id}")
        ->assertPresent('[role="dialog"]')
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

it('SCHED-04, D-91, D-289: tambah pengecualian menyimpan, menampilkan toast, memulihkan tab di URL, dan menambah baris baru', function () {
    $owner = scheduleDoctor();

    $page = schedulePage('?tab=exceptions')
        ->click('@add-exception-button')
        ->assertPresent('[role="dialog"]');
    pickDate($page, '#date', '2036-11-11');
    $page->fill('#reason', 'Seminar')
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

    $page = schedulePage('?tab=exceptions')
        ->click('@add-exception-button')
        ->assertPresent('[role="dialog"]');
    pickDate($page, '#date', '2036-11-11');
    $page->press('@save-exception-button')
        ->assertSeeIn('#date-error', 'Tanggal sudah dipakai.')
        ->assertAttribute('#date', 'aria-invalid', 'true')
        ->assertScript('document.activeElement.id', 'date')
        ->assertPresent('[role="dialog"]');

    expect(ScheduleException::query()->count())->toBe(1);
});

it('SCHED-04, D-91, D-289: ubah pengecualian menyimpan alasan baru dan memperbarui baris', function () {
    $owner = scheduleDoctor();
    $exception = ownerException($owner, ['date' => '2036-11-10', 'reason' => 'Cuti']);

    $page = schedulePage('?tab=exceptions')
        ->click("@edit-exception-{$exception->id}")
        ->assertPresent('[role="dialog"]')
        ->fill('#reason', 'Cuti bersama')
        ->press('@save-exception-button')
        ->assertSee('Pengecualian jadwal berhasil diperbarui.')
        ->assertSeeIn("@exception-{$exception->id}", 'Cuti bersama');

    // D-289: sel terpisah (dulu "Cuti bersama · Cabang Cempaka").
    expect(exceptionCells($page, $exception->id))->toBe(['Senin, 10 November 2036', 'Cuti bersama', 'Cabang Cempaka'])
        ->and($exception->refresh()->reason)->toBe('Cuti bersama');
});

it('design/06-accessibility.md §Fokus keyboard: sheet mengurung fokus, Esc menutup, dan fokus kembali ke tombol Ubah', function () {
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

it('domains/03-schedule-sessions/tests.md §2: keyboard — Enter pada tab pindah tab, Enter pada tombol utama membuka sheet, Enter di field mengirim, fokus kembali ke pemicu', function () {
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
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    pickDate($page, '#date', '2036-11-12');
    $page->keys('#reason', ['Enter'])
        ->assertSee('Pengecualian jadwal berhasil ditambahkan.');

    expect(ScheduleException::query()->count())->toBe(1);

    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-exception-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03-layout-navigation.md §6, design/03-layout-navigation-tab.md §7, design/04-components/01-buttons-forms.md §1: tanpa scroll horizontal, satu h1, target sentuh sesuai lebar; di ponsel tabel menjadi daftar tanpa header terlihat', function () {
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

        if ($width === 390) {
            // design/03-layout-navigation.md §6 (digabung dari tes ponsel, D-402): header tabel disembunyikan dan baris setinggi daftar.
            expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"schedule-{$schedule->id}\"]').getBoundingClientRect().height"))
                ->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        $page->click('@add-schedule-button')->assertPresent('[role="dialog"]');
        expect($page->script(scheduleHorizontalScroll()))->toBeFalse("lebar {$width}");

        $exceptions->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@exception-{$exception->id}", 'Senin, 10 November 2036');
        expect($exceptions->script(scheduleHorizontalScroll()))->toBeFalse("lebar {$width}");
    }
});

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

it('SCHED-14, D-85, D-96: simpan toleransi baru menampilkan toast, nilai aktif, pengubah terakhir, dan tetap di tab', function () {
    $owner = scheduleDoctor();
    ownerSchedule($owner); // PK-24: batas toleransi = menit jadwal terpanjang (120)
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

it('SCHED-14, design/04-components/01-buttons-forms.md §5, D-96: galat 422 tampil di bawah field dengan aria-describedby dan fokus ke field', function () {
    $owner = scheduleDoctor();
    ownerSchedule($owner);
    $owner->doctor->update(['late_after_minutes' => 10]);
    $field = 'late_after_minutes_'.$owner->doctor->id;

    schedulePage('?tab=late-tolerance')
        ->fill('#'.$field, '')
        ->press('@save-'.toleranceBlock($owner))
        ->assertSeeIn("#{$field}-error", 'Toleransi keterlambatan wajib diisi.')
        ->assertAttribute("#{$field}", 'aria-invalid', 'true')
        ->assertAttribute("#{$field}", 'aria-describedby', "{$field}-error {$field}-max-help")
        ->assertScript('document.activeElement.id', $field)
        ->assertDontSee('berhasil diperbarui')
        ->assertNoJavaScriptErrors();

    expect($owner->doctor->refresh()->late_after_minutes)->toBe(10);
});

it('domains/03-schedule-sessions/tests.md §2, design/06-accessibility.md §Fokus keyboard, D-96: keyboard — Enter pada tab membuka tab, Enter di field mengirim, fokus terlihat', function () {
    $owner = scheduleDoctor();
    ownerSchedule($owner);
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

it('NFR-01, design/03-layout-navigation-tab.md §7, design/04-components/01-buttons-forms.md §1: tab Toleransi tanpa scroll horizontal, satu h1, target sentuh sesuai lebar', function () {
    $owner = scheduleDoctor('Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak');
    ownerSchedule($owner);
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

it('PK-24, D-648, SCHED-14: tab Toleransi tanpa jadwal menonaktifkan isian dan Simpan dengan teks "Buat jadwal praktik dulu"; dengan jadwal tampil "Maksimal {n} menit." dan nilai di atas batas ditolak di bawah isian dengan fokus', function () {
    $owner = scheduleDoctor();
    $id = $owner->doctor->id;
    $field = "late_after_minutes_{$id}";

    $page = schedulePage('?tab=late-tolerance')
        ->assertSeeIn("#{$field}-no-schedule", 'Buat jadwal praktik dulu')
        ->assertAttribute("#{$field}", 'aria-describedby', "{$field}-no-schedule")
        ->assertDontSee('Maksimal');
    expect($page->script("() => document.getElementById('{$field}').disabled"))->toBeTrue()
        ->and($page->script("() => document.querySelector('[data-test=\"save-late-tolerance-{$id}\"]').disabled"))->toBeTrue();

    ownerSchedule($owner); // 08.00–10.00: batas 120 menit

    $page = schedulePage('?tab=late-tolerance')
        ->assertSeeIn("#{$field}-max-help", 'Maksimal 120 menit.')
        ->assertAttribute("#{$field}", 'aria-describedby', "{$field}-max-help")
        ->assertDontSee('Buat jadwal praktik dulu')
        ->fill("#{$field}", '121')
        ->press("@save-late-tolerance-{$id}")
        ->assertSeeIn("#{$field}-error", 'Toleransi keterlambatan maksimal 120 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.')
        ->assertAttribute("#{$field}", 'aria-invalid', 'true')
        ->assertAttribute("#{$field}", 'aria-describedby', "{$field}-error {$field}-max-help")
        ->assertScript('document.activeElement.id', $field)
        ->assertNoJavaScriptErrors();
    expect($owner->doctor->refresh()->late_after_minutes)->toBe(15);

    $page->fill("#{$field}", '120')->press("@save-late-tolerance-{$id}")
        ->assertSee('Toleransi keterlambatan berhasil diperbarui.')
        ->assertNoJavaScriptErrors();
    expect($owner->doctor->refresh()->late_after_minutes)->toBe(120);
});

it('PK-23, PK-24, D-647, D-648, design/04-components/01-buttons-forms.md §5: Tambah jadwal untuk dokter tanpa toleransi memintanya; durasi di atas jam praktik dan toleransi di atas batas ditolak di bawah isiannya dan tidak ada yang tersimpan; yang sah menyimpan jadwal dan toleransi', function () {
    $owner = scheduleDoctor(lateAfterMinutes: null);

    $page = schedulePage()->click('@add-schedule-button');
    pickOption($page, 'day_of_week', 'Rabu');
    $page->assertSee('Toleransi keterlambatan (menit)')
        ->fill('#start_time', '09:00')
        ->fill('#end_time', '11:00')
        ->fill('#session_duration_minutes', '30')
        ->press('@save-schedule-button')
        ->assertSeeIn('#late_after_minutes-error', 'Toleransi keterlambatan wajib diisi.')
        ->assertAttribute('#late_after_minutes', 'aria-invalid', 'true')
        ->assertAttribute('#late_after_minutes', 'aria-describedby', 'late_after_minutes-error')
        ->assertScript('document.activeElement.id', 'late_after_minutes')
        ->assertPresent('[role="dialog"]');
    expect(PracticeSchedule::query()->count())->toBe(0);

    $page->fill('#session_duration_minutes', '121')->fill('#late_after_minutes', '30')
        ->press('@save-schedule-button')
        ->assertSeeIn('#session_duration_minutes-error', 'Durasi sesi maksimal 120 menit, sepanjang jam praktik jadwal ini.')
        ->assertScript('document.activeElement.id', 'session_duration_minutes');
    expect(PracticeSchedule::query()->count())->toBe(0);

    $page->fill('#session_duration_minutes', '30')->fill('#late_after_minutes', '121')
        ->press('@save-schedule-button')
        ->assertSeeIn('#late_after_minutes-error', 'Toleransi keterlambatan maksimal 120 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.')
        ->assertScript('document.activeElement.id', 'late_after_minutes');
    expect(PracticeSchedule::query()->count())->toBe(0)
        ->and($owner->doctor->refresh()->late_after_minutes)->toBeNull();

    $page->fill('#late_after_minutes', '30')->press('@save-schedule-button')
        ->assertSee('Jadwal rutin berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();
    expect(PracticeSchedule::query()->sole()->session_duration_minutes)->toBe(30)
        ->and($owner->doctor->refresh()->late_after_minutes)->toBe(30);

    // Dokter yang sudah punya toleransi tidak ditanya lagi.
    $page->click('@add-schedule-button')->assertDontSee('Toleransi keterlambatan (menit)');
});

/** Alasan pengecualian di batas dua baris (tabel dengan kolom Dokter), per lebar layar. */
const EXCEPTION_BOUNDARY_REASONS = [
    768 => 'Gigi geraham bawah kiri sudah ditambal dengan bahan komposit dan permukaannya',
    800 => 'Gigi geraham bawah kiri sudah ditambal dengan bahan komposit dan permukaannya dipoles',
    1024 => 'geraham bawah kiri sudah ditambal dengan bahan komposit dan permukaannya',
];

it('PK-64, design/04-components/03-tables-lists.md §Tampilkan selengkapnya, D-955: alasan pengecualian jadwal (dengan kolom Dokter) tidak menggoyang tombol Ubah di 768/800/1024', function () {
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
    $exception = ScheduleException::factory()->create([
        'doctor_id' => $second->doctor->id, 'branch_id' => $branch->id, 'date' => '2036-11-10', 'reason' => EXCEPTION_BOUNDARY_REASONS[768],
    ]);
    $this->actingAs($assistant);
    $row = "[data-test=\"exception-{$exception->id}\"]";

    $page = schedulePage('?tab=exceptions', 768);

    foreach (EXCEPTION_BOUNDARY_REASONS as $width => $text) {
        $exception->update(['reason' => $text]);
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("{$row} button[aria-controls]");

        expect(expandableTextPositions($page, "[data-test=\"edit-exception-{$exception->id}\"]"))->toHaveCount(1, "lebar {$width}: tombol Ubah bergoyang");
        expect(expandableTextLines($page, "{$row} p.break-words"))->toBe([3, 2], "lebar {$width}: teks bukan di batas dua baris");
    }
});
