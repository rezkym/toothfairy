<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentCancelledWithSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;

/**
 * SCHED-06, SCHED-08, SCHED-09; halaman `staff/sessions/index` (domains/03-schedule-sessions/ui.md §2, teks & pola D-102): filter tanggal/dokter/cabang,
 * tabel design/04-components/03-tables-lists.md §Tabel dan bingkai gulir + design/03-layout-navigation.md §6, badge SessionState design/04-components/02-cards-alerts-badges.md §8.2, sheet design/04-components/05-overlays-feedback.md §2, field design/04-components/01-buttons-forms.md §3,
 * menu "Sesi" design/03-layout-navigation-sidebar.md §2.1; kontrak D-100 (domains/03-schedule-sessions/backend.md §1, §5). SCHED-12: badge "Terdampak" + daftar baca-saja di sheet Ubah sesi
 * (MT-T3.4-02, kontrak D-103, tampilan D-104).
 */
const SESSION_TABLE = '[data-test="session-table"]';
const SESSION_DATE = '2036-11-10';

/**
 * PK-58, D-678: sesi manual paling jauh 12 bulan ke depan, jadi tes yang membuat sesi lewat formulir pada SESSION_DATE (2036) membekukan jam sehari sebelumnya;
 * pengujian Browser Pest melayani browser dari proses PHP yang sama, sehingga `travelTo` berlaku untuk permintaan browser.
 */
function freezeBeforeSessionDate(): void
{
    test()->travelTo(CarbonImmutable::parse('2036-11-09 03:00:00', 'UTC'));
}

/** Dokter pemilik praktik di satu cabang WIB, kuota default pengaturan = 9; toleransi bawaan 15 (PK-24, D-648: kosong = form Buat sesi manual memintanya). */
function sessionDoctor(string $branchName = 'Cabang Cempaka', string $timezone = 'Asia/Jakarta', ?int $lateAfterMinutes = 15): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => $lateAfterMinutes]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => $branchName, 'timezone' => $timezone]);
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

/** Sheet terbuka (`data-state="open"`) dan semua animasinya selesai — syarat sebelum membuka Select di dalamnya (D-111 butir 6: ganti `->wait()` tetap). */
const SESSION_SHEET_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

function pickSessionOption(mixed $page, string $field, string $label): mixed
{
    // Filter halaman (`filter-*`) tidak berada di sheet; field lain dibuka di sheet yang animasinya harus selesai dulu.
    if (! str_starts_with($field, 'filter-')) {
        $page->assertPresent('[role="dialog"]')->assertScript(SESSION_SHEET_SETTLED);
    }

    return $page->click("#{$field}")->click('[role="option"]:has-text("'.$label.'")');
}

it('design/05-ux-writing.md §15.1, §15.3, design/04-components/02-cards-alerts-badges.md §8.2, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, D-288: terisi rata kanan tabular-nums, badge tone per state, urut props, zona cabang', function () {
    $owner = sessionDoctor('Cabang Timur', 'Asia/Makassar');
    $cancelled = ownerSession($owner, '2036-11-10 05:00:00', ['state' => SessionState::Cancelled]);
    $open = ownerSession($owner, '2036-11-10 00:00:00');
    $closed = ownerSession($owner, '2036-11-10 02:00:00', ['state' => SessionState::Closed]);

    $page = sessionPage()
        ->assertSeeIn("@session-{$open->id}", '08.00–08.30 WITA')
        ->assertSeeIn("[data-test=\"session-{$closed->id}\"] [data-slot=\"badge\"]", 'Ditutup')
        ->assertSeeIn("[data-test=\"session-{$cancelled->id}\"] [data-slot=\"badge\"]", 'Dibatalkan')
        ->assertSeeIn(SESSION_RANGE, '1–3 dari 3');

    $badgeTone = fn (AppointmentSession $session) => $page->script("() => document.querySelector('[data-test=\"session-{$session->id}\"] [data-slot=\"badge\"]').dataset.tone");
    expect($badgeTone($open))->toBe('success')
        ->and($badgeTone($closed))->toBe('neutral')
        ->and($badgeTone($cancelled))->toBe('danger')
        ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"session-{$open->id}-filled\"]')).fontVariantNumeric"))->toContain('tabular-nums')
        ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"session-{$open->id}-filled\"]')).textAlign"))->toBe('right')
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="session-table"] tbody tr\')].map((row) => row.dataset.test)'))
        ->toBe(["session-{$open->id}", "session-{$closed->id}", "session-{$cancelled->id}"]);
});

it('SCHED-08, D-102, D-291, D-292: filter tanggal (popover kalender), dokter, dan cabang langsung diterapkan lewat URL', function () {
    $owner = sessionDoctor();
    $second = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Melati', 'timezone' => 'Asia/Jakarta']);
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

it('SCHED-06, D-100, D-102, D-292: buat sesi manual menyimpan, toast, dan tetap di tanggal filter', function () {
    freezeBeforeSessionDate();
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

it('SCHED-06, SCHED-10, design/04-components/01-buttons-forms.md §5: galat buat sesi di bawah field dengan aria dan fokus ke field pertama', function () {
    freezeBeforeSessionDate();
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
        ->assertSeeIn('#date', '10 Nov 2036')
        ->assertValue('input[name="date"]', SESSION_DATE)
        ->assertValue('#start_time', '08.00')
        ->assertValue('#end_time', '08.30')
        ->assertValue('#capacity', '5')
        ->assertSeeIn('#capacity-hint', '2 pendaftar memakai kuota.')
        ->assertSeeIn('label[for="state"]', 'Status')
        ->assertSeeIn('#state', 'Dibuka')
        ->fill('#capacity', '1')
        ->press('@save-session-button')
        ->assertSeeIn('#capacity-error', 'Kuota tidak boleh kurang dari 2 pendaftar yang memakai kuota.')
        ->assertAttribute('#capacity', 'aria-invalid', 'true')
        ->assertAttribute('#capacity', 'aria-describedby', 'capacity-error capacity-hint capacity-max-help')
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

it('SCHED-12, PK-27, PK-28a, D-436, D-453, D-857: pembatalan sesi berpendaftar (lewat dialog Kirim WhatsApp) ikut membatalkan pendaftarannya dan menghasilkan notifikasi pembatalan', function () {
    Queue::fake();
    $owner = sessionDoctor();
    $session = ownerSession($owner);
    $appointment = Appointment::factory()->create(['appointment_session_id' => $session->id]);

    $page = sessionPage()->click("@edit-session-{$session->id}");
    pickSessionOption($page, 'state', 'Dibatalkan');
    $page->press('@save-session-button')
        ->assertScript(SESSION_WHATSAPP_SETTLED)
        ->click('@whatsapp-send-confirm')
        ->assertSee('Sesi berhasil diperbarui.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("[data-test=\"session-{$session->id}\"] [data-slot=\"badge\"]", 'Dibatalkan');

    expect($session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($appointment->cancelled_by_user_id)->toBe($owner->id)
        ->and($appointment->cancellation_reason)->toBe('Sesi dibatalkan oleh klinik.');
    expect($appointment->patient->accountUser->notifications()->sole()->type)->toBe(AppointmentCancelledWithSession::class);
});

/** Pendaftaran Terdaftar milik pasien dengan HP dan akun yang diatur (data daftar terdampak PK-28b). */
function sessionBooking(AppointmentSession $session, string $name, ?string $phone, bool $hasAccount, AppointmentStatus $status = AppointmentStatus::Registered): Appointment
{
    return Appointment::factory()->create([
        'patient_id' => Patient::factory()->create([
            'name' => $name, 'phone' => $phone,
            'account_user_id' => $hasAccount ? User::factory()->create()->id : null,
        ])->id,
        'appointment_session_id' => $session->id, 'status' => $status,
    ]);
}

it('SCHED-12, PK-28b, D-645, D-858, D-104: sesi yang dibatalkan tetap bertanda Terdampak dan sheet Ubah sesi menampilkan HP, "Tanpa akun", keterangan, dan "Nomor HP belum ada." tanpa gulir mendatar di 390/768/1440', function () {
    Queue::fake();
    $owner = sessionDoctor();
    $session = ownerSession($owner);
    $withAccount = sessionBooking($session, 'Siti Aminah', '6281234567890', true);
    $noAccount = sessionBooking($session, 'Budi Santoso', '6285612345678', false);
    $noPhone = sessionBooking($session, 'Nama Pasien Yang Cukup Panjang Sekali Untuk Menguji Tata Letak Daftar Terdampak', null, false);

    $page = sessionPage()->click("@edit-session-{$session->id}");
    pickSessionOption($page, 'state', 'Dibatalkan');
    $page->press('@save-session-button')->assertScript(SESSION_WHATSAPP_SETTLED)->click('@whatsapp-send-confirm')
        ->assertSee('Sesi berhasil diperbarui.')->assertMissing('[role="dialog"]');

    expect($session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and($noAccount->refresh()->status)->toBe(AppointmentStatus::Cancelled);

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga sheet yang terbuka di lebar sebelumnya tertutup lagi.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("[data-test=\"session-{$session->id}\"] [data-slot=\"badge\"]", 'Dibatalkan')
            ->assertSeeIn("@session-{$session->id}-affected", 'Terdampak')
            ->click("@edit-session-{$session->id}")
            ->assertScript(SESSION_SHEET_SETTLED);

        $page->assertSeeIn("@affected-phone-{$withAccount->id}", '0812 3456 7890')
            ->assertSeeIn("@affected-phone-{$noAccount->id}", '0856 1234 5678')
            ->assertSeeIn("@affected-phone-{$noPhone->id}", 'Nomor HP belum ada.')
            ->assertMissing("@affected-no-account-{$withAccount->id}")
            ->assertSeeIn("@affected-no-account-{$noAccount->id}", 'Tanpa akun')
            ->assertSeeIn("@affected-no-account-{$noPhone->id}", 'Tanpa akun')
            ->assertSeeIn('@affected-appointments-no-account-note', 'Pasien tanpa akun tidak mendapat notifikasi di website. Bila pesan WhatsApp tidak dikirim, hubungi lewat nomor HP.')
            ->assertSeeIn("[data-test=\"affected-appointment-{$withAccount->id}\"] [data-slot=\"badge\"]", 'Dibatalkan');

        // design/02-design-tokens.md §5: "Tanpa akun" = warning-soft (#FFFBEB), Dibatalkan = neutral (muted), sebagai warna terhitung.
        expect($page->script(sessionColorHex("[data-test=\"affected-no-account-{$noAccount->id}\"]", 'backgroundColor')))->toBe('#FFFBEB', "lebar {$width}");
        // Daftar tetap baca-saja, tanpa gulir mendatar di halaman maupun di baris, dan nomor HP tidak terpotong.
        expect($page->script(sessionHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => document.querySelectorAll('[data-test=\"affected-appointments\"] a, [data-test=\"affected-appointments\"] button').length"))->toBe(0, "lebar {$width}")
            ->and($page->script("() => [...document.querySelectorAll('[data-test^=\"affected-appointment-\"]')].filter((row) => row.tagName === 'LI').every((row) => row.scrollWidth <= row.clientWidth)"))->toBeTrue("lebar {$width}")
            ->and($page->script("() => { const phone = document.querySelector('[data-test=\"affected-phone-{$noAccount->id}\"]'); return phone.getClientRects().length === 1; }"))->toBeTrue("lebar {$width}")
            ->and($page->script("() => { const name = document.querySelector('[data-test=\"affected-appointment-{$noPhone->id}\"] p'); return name.scrollWidth <= name.clientWidth; }"))->toBeTrue("lebar {$width}");
    }
});

it('SCHED-12, PK-28b, D-645, D-857, design/04-components/01-buttons-forms.md §5: pasien Sedang Diperiksa menahan pembatalan sesi; galatnya tampil di bawah isian Status dengan fokus dan aria-describedby tanpa gulir mendatar di 390/768/1440', function () {
    Queue::fake();
    $owner = sessionDoctor();
    $session = ownerSession($owner);
    $inService = sessionBooking($session, 'Siti Aminah', '6281234567890', true, AppointmentStatus::InService);
    $registered = sessionBooking($session, 'Budi Santoso', '6285612345678', true);

    $page = visit('/staff/sessions?date='.SESSION_DATE);

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->click("@edit-session-{$session->id}");
        pickSessionOption($page, 'state', 'Dibatalkan');
        $page->press('@save-session-button')
            ->assertScript(SESSION_WHATSAPP_SETTLED)
            ->click('@whatsapp-send-confirm')
            ->assertMissing('@whatsapp-send-dialog')
            ->assertSeeIn('#state-error', 'Sesi tidak dapat dibatalkan karena Siti Aminah sedang diperiksa. Tandai pasien itu Selesai dulu, lalu batalkan sesi.')
            ->assertAttribute('#state', 'aria-invalid', 'true')
            ->assertAttribute('#state', 'aria-describedby', 'state-error')
            ->assertScript('document.activeElement.id', 'state')
            ->assertPresent('[role="dialog"]');

        expect($page->script("() => document.getElementById('state-error').getBoundingClientRect().top >= document.getElementById('state').getBoundingClientRect().bottom"))->toBeTrue("lebar {$width}")
            ->and($page->script(sessionHorizontalScroll()))->toBeFalse("lebar {$width}");
    }

    // Tidak ada yang berubah: sesi masih Dibuka, kedua pendaftaran utuh, dan tidak ada notifikasi pembatalan.
    expect($session->refresh()->state)->toBe(SessionState::Open)
        ->and($inService->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($registered->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($registered->patient->accountUser->notifications()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('domains/03-schedule-sessions/tests.md §2: keyboard — fokus terlihat, Enter membuka sheet, Enter di field mengirim, fokus kembali ke pemicu', function () {
    freezeBeforeSessionDate();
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

/** Warna latar/teks elemen sebagai hex (canvas menormalkan oklch → sRGB), agar token dapat dibandingkan (pola `revokeColorHex`). */
function sessionColorHex(string $selector, string $property): string
{
    return <<<JS
        () => {
            const color = getComputedStyle(document.querySelector('{$selector}')).{$property};
            const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            context.fillStyle = color;
            context.fillRect(0, 0, 1, 1);
            const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;

            return '#' + [red, green, blue].map((value) => value.toString(16).padStart(2, '0')).join('').toUpperCase();
        }
        JS;
}

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, D-104: tanpa scroll horizontal, satu h1, target sentuh sesuai lebar; di ponsel tabel menjadi daftar tanpa header terlihat; badge dan daftar terdampak tidak melebar', function () {
    $owner = sessionDoctor('Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak');
    $session = ownerSession($owner);
    [$appointment, $registered] = affectSession($session, [
        ['Nama Pasien Yang Cukup Panjang Sekali Untuk Menguji Tata Letak Daftar', 'BK-20361110-0001', AppointmentStatus::PendingApproval],
        ['Pasien Terdaftar', 'BK-20361110-0002', AppointmentStatus::Registered],
    ]);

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

        if ($width === 390) {
            // design/03-layout-navigation.md §6 (digabung dari tes ponsel, D-402): header tabel disembunyikan dan baris setinggi daftar.
            expect($page->script('() => getComputedStyle(document.querySelector("main table thead")).position'))->toBe('absolute', "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"session-{$session->id}\"]').getBoundingClientRect().height"))
                ->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        // D-104 (digabung dari tes badge dan daftar terdampak, D-402): badge terlihat dan sheet Ubah sesi memuat daftar tanpa melebar.
        $page->assertVisible("@session-{$session->id}-affected")
            ->click("@edit-session-{$session->id}")
            ->assertVisible("@affected-appointment-{$appointment->id}")
            ->assertSeeIn("[data-test=\"affected-appointment-{$appointment->id}\"] [data-slot=\"badge\"]", 'Menunggu Persetujuan')
            ->assertSeeIn("[data-test=\"affected-appointment-{$registered->id}\"] [data-slot=\"badge\"]", 'Terdaftar');
        // design/02-design-tokens.md §5 (D-104 butir 4): Menunggu Persetujuan = warning-soft (#FFFBEB), Terdaftar = info-soft (#EFF6FF), sebagai warna terhitung.
        expect($page->script(sessionColorHex("[data-test=\"affected-appointment-{$appointment->id}\"] [data-slot=\"badge\"]", 'backgroundColor')))->toBe('#FFFBEB', "lebar {$width}")
            ->and($page->script(sessionColorHex("[data-test=\"affected-appointment-{$registered->id}\"] [data-slot=\"badge\"]", 'backgroundColor')))->toBe('#EFF6FF', "lebar {$width}");
        expect($page->script(sessionHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => { const row = document.querySelector('[data-test=\"affected-appointment-{$appointment->id}\"]'); return row.scrollWidth <= row.clientWidth; }"))->toBeTrue("lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

        $page->click('@add-session-button')->assertPresent('[role="dialog"]');
        expect($page->script(sessionHorizontalScroll()))->toBeFalse("lebar {$width}");
    }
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

it('domains/03-schedule-sessions/tests.md §2, design/06-accessibility.md §Fokus keyboard, D-104: keyboard — Tab dari awal halaman mencapai Ubah, Enter atau klik membuka sheet berisi daftar terdampak, fokus terkurung, Esc kembali ke pemicu', function () {
    $owner = sessionDoctor();
    $session = ownerSession($owner);
    [$appointment] = affectSession($session, [['Siti Aminah', 'BK-20361110-0001', AppointmentStatus::Registered]]);

    $page = sessionPage();
    // design/06-accessibility.md §Fokus keyboard (digabung dari tes sheet mengurung fokus, D-402): dibuka dengan klik, 12 kali Tab tetap di dalam sheet, Esc mengembalikan fokus.
    $page->click("@edit-session-{$session->id}")->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 12; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "edit-session-{$session->id}");

    // Dari awal halaman: Tab sampai tombol Ubah (batas atas tetap, 06-testing-pola-browser.md §Keyboard saja), fokus terlihat, lalu Enter membuka sheet.
    $page->refresh()->assertNoJavaScriptErrors();
    tabUntilFocused($page, "edit-session-{$session->id}");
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

it('PK-24, D-648, design/04-components/01-buttons-forms.md §5: Buat sesi manual untuk dokter tanpa toleransi memintanya, galatnya di bawah isian dengan fokus dan tidak ada sesi tersimpan; yang sah menyimpan sesi dan toleransi', function () {
    freezeBeforeSessionDate();
    $owner = sessionDoctor(lateAfterMinutes: null);

    $page = sessionPage()
        ->click('@add-session-button')
        ->assertSee('Toleransi keterlambatan (menit)')
        ->fill('#start_time', '13:00')
        ->fill('#end_time', '13:45')
        ->fill('#capacity', '4')
        ->press('@save-session-button')
        ->assertSeeIn('#late_after_minutes-error', 'Toleransi keterlambatan wajib diisi.')
        ->assertAttribute('#late_after_minutes', 'aria-invalid', 'true')
        ->assertAttribute('#late_after_minutes', 'aria-describedby', 'late_after_minutes-error')
        ->assertScript('document.activeElement.id', 'late_after_minutes')
        ->assertPresent('[role="dialog"]');
    expect(AppointmentSession::query()->count())->toBe(0);

    $page->fill('#late_after_minutes', '46')->press('@save-session-button')
        ->assertSeeIn('#late_after_minutes-error', 'Toleransi keterlambatan maksimal 45 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.')
        ->assertScript('document.activeElement.id', 'late_after_minutes');
    expect(AppointmentSession::query()->count())->toBe(0)
        ->and($owner->doctor->refresh()->late_after_minutes)->toBeNull();

    $page->fill('#late_after_minutes', '30')->press('@save-session-button')
        ->assertSee('Sesi manual berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();
    expect(AppointmentSession::query()->sole()->capacity)->toBe(4)
        ->and($owner->doctor->refresh()->late_after_minutes)->toBe(30);

    // Dokter yang sudah punya toleransi tidak ditanya lagi.
    $page->click('@add-session-button')->assertDontSee('Toleransi keterlambatan (menit)');
});

// Dialog "Beri tahu N pasien" terbuka, animasi selesai, dan daftar penerima sudah dimuat (D-847).
const SESSION_WHATSAPP_SETTLED = '() => { const dialog = document.querySelector(\'[data-test="whatsapp-send-dialog"]\'); return dialog !== null && dialog.dataset.state === "open" && dialog.querySelector(\'[data-test="whatsapp-recipients"]\') !== null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

it('D-845, D-847, D-850, domains/03-schedule-sessions/ui.md, domains/09-notifications/ui.md §3.3: ubah jam sesi berpendaftar → dialog "Beri tahu N pasien" dengan kotak per pasien dan Alasan (opsional); Simpan perubahan menyimpan jam dan mengantrekan pesan; tanpa gulir mendatar di 390/768/1440', function () {
    Queue::fake();
    freezeBeforeSessionDate();
    $owner = sessionDoctor();
    $session = ownerSession($owner, '2036-11-10 02:00:00');
    $siti = sessionBooking($session, 'Siti Aminah', '6281234567890', false);
    $budi = sessionBooking($session, 'Budi Santoso', '6281299990000', false);
    $page = sessionPage();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->click("@edit-session-{$session->id}")->assertScript(SESSION_SHEET_SETTLED)
            ->fill('#start_time', '09:30')
            ->fill('#end_time', '10:00')
            ->press('@save-session-button')
            ->assertScript(SESSION_WHATSAPP_SETTLED)
            ->assertSeeIn('@whatsapp-send-dialog', 'Beri tahu 2 pasien tentang perubahan jam sesi?')
            ->assertSeeIn("@whatsapp-recipient-{$siti->id}", 'Siti Aminah · 0812 3456 7890')
            ->assertAttribute('[aria-label="Kirim ke Budi Santoso"]', 'data-state', 'checked')
            ->assertSeeIn('label[for="whatsapp_reason"]', 'Alasan (opsional)')
            ->assertAttribute('#whatsapp_reason', 'maxlength', '255')
            ->assertSeeIn('@whatsapp-reason-hint', 'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.')
            ->assertSeeIn('@whatsapp-send-confirm', 'Simpan perubahan')
            ->assertScript('document.activeElement.dataset.test', 'whatsapp-send-back');
        expect($page->script(sessionHorizontalScroll()))->toBeFalse("dialog sesi, lebar {$width}");
        // Kembali = sesi belum disimpan, sheet tetap terbuka dengan isian utuh.
        $page->click('@whatsapp-send-back')->assertMissing('@whatsapp-send-dialog')->assertPresent('[role="dialog"]');
        expect($session->fresh()->starts_at->format('Y-m-d H:i'))->toBe('2036-11-10 02:00', "belum tersimpan, lebar {$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }

    $page->click("@edit-session-{$session->id}")->assertScript(SESSION_SHEET_SETTLED)
        ->fill('#start_time', '09:30')
        ->fill('#end_time', '10:00')
        ->press('@save-session-button')
        ->assertScript(SESSION_WHATSAPP_SETTLED)
        ->fill('#whatsapp_reason', 'Dokter ada rapat pagi')
        ->click('[aria-label="Kirim ke Budi Santoso"]')
        ->click('@whatsapp-send-confirm')
        ->assertSee('Sesi berhasil diperbarui.')
        ->assertMissing('@whatsapp-send-dialog')
        ->assertMissing('[role="dialog"]');

    expect($session->fresh()->starts_at->format('Y-m-d H:i'))->toBe('2036-11-10 02:30')
        ->and(AppointmentWhatsappMessage::query()->pluck('appointment_id')->all())->toBe([$siti->id])
        ->and(AppointmentWhatsappMessage::query()->sole()->reason)->toBe('Dokter ada rapat pagi');
});

it('D-847, D-856, domains/03-schedule-sessions/ui.md: ubah jam sesi tanpa pendaftar menyimpan langsung tanpa dialog WhatsApp', function () {
    Queue::fake();
    freezeBeforeSessionDate();
    $owner = sessionDoctor();
    $session = ownerSession($owner, '2036-11-10 02:00:00');

    sessionPage()->click("@edit-session-{$session->id}")->assertScript(SESSION_SHEET_SETTLED)
        ->fill('#start_time', '09:30')
        ->fill('#end_time', '10:00')
        ->press('@save-session-button')
        ->assertSee('Sesi berhasil diperbarui.')
        ->assertMissing('@whatsapp-send-dialog');

    expect($session->fresh()->starts_at->format('Y-m-d H:i'))->toBe('2036-11-10 02:30');
    Queue::assertNothingPushed();
});

it('D-845, D-847, D-857, domains/03-schedule-sessions/ui.md, domains/09-notifications/ui.md §3.3: batal sesi berpendaftar → dialog "Beri tahu N pasien tentang pembatalan sesi?" dengan kotak per pasien dan Alasan (opsional); Simpan perubahan membatalkan sesi dan mengantrekan pesan hanya untuk yang tercentang; tanpa gulir mendatar di 390/768/1440', function () {
    Queue::fake();
    $owner = sessionDoctor();
    $session = ownerSession($owner, '2036-11-10 02:00:00');
    $siti = sessionBooking($session, 'Siti Aminah', '6281234567890', false);
    $budi = sessionBooking($session, 'Budi Santoso', '6281299990000', false);
    $page = sessionPage();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->click("@edit-session-{$session->id}")->assertScript(SESSION_SHEET_SETTLED);
        pickSessionOption($page, 'state', 'Dibatalkan');
        $page->press('@save-session-button')
            ->assertScript(SESSION_WHATSAPP_SETTLED)
            ->assertSeeIn('@whatsapp-send-dialog', 'Beri tahu 2 pasien tentang pembatalan sesi?')
            ->assertSeeIn("@whatsapp-recipient-{$siti->id}", 'Siti Aminah · 0812 3456 7890')
            ->assertAttribute('[aria-label="Kirim ke Budi Santoso"]', 'data-state', 'checked')
            ->assertSeeIn('label[for="whatsapp_reason"]', 'Alasan (opsional)')
            ->assertAttribute('#whatsapp_reason', 'maxlength', '255')
            ->assertSeeIn('@whatsapp-reason-hint', 'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.')
            ->assertSeeIn('@whatsapp-send-confirm', 'Simpan perubahan')
            ->assertScript('document.activeElement.dataset.test', 'whatsapp-send-back');
        expect($page->script(sessionHorizontalScroll()))->toBeFalse("dialog batal sesi, lebar {$width}");
        // Kembali = sesi belum dibatalkan, sheet tetap terbuka.
        $page->click('@whatsapp-send-back')->assertMissing('@whatsapp-send-dialog')->assertPresent('[role="dialog"]');
        expect($session->fresh()->state)->toBe(SessionState::Open, "belum tersimpan, lebar {$width}")
            ->and($siti->fresh()->status)->toBe(AppointmentStatus::Registered);
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }

    $page->click("@edit-session-{$session->id}")->assertScript(SESSION_SHEET_SETTLED);
    pickSessionOption($page, 'state', 'Dibatalkan');
    $page->press('@save-session-button')
        ->assertScript(SESSION_WHATSAPP_SETTLED)
        ->fill('#whatsapp_reason', 'Dokter berhalangan hadir')
        ->click('[aria-label="Kirim ke Budi Santoso"]')
        ->click('@whatsapp-send-confirm')
        ->assertSee('Sesi berhasil diperbarui.')
        ->assertMissing('@whatsapp-send-dialog')
        ->assertMissing('[role="dialog"]');

    expect($session->fresh()->state)->toBe(SessionState::Cancelled)
        ->and($siti->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($budi->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($budi->fresh()->cancellation_reason)->toBe('Sesi dibatalkan oleh klinik.')
        ->and(AppointmentWhatsappMessage::query()->pluck('appointment_id')->all())->toBe([$siti->id])
        ->and(AppointmentWhatsappMessage::query()->sole()->reason)->toBe('Dokter berhalangan hadir');
});

it('D-857, domains/03-schedule-sessions/ui.md: batal sesi tanpa pendaftaran yang ikut batal menyimpan langsung tanpa dialog WhatsApp', function () {
    Queue::fake();
    $owner = sessionDoctor();
    $session = ownerSession($owner, '2036-11-10 02:00:00');
    sessionBooking($session, 'Siti Aminah', '6281234567890', false, AppointmentStatus::Completed);

    $page = sessionPage()->click("@edit-session-{$session->id}")->assertScript(SESSION_SHEET_SETTLED);
    pickSessionOption($page, 'state', 'Dibatalkan');
    $page->press('@save-session-button')
        ->assertSee('Sesi berhasil diperbarui.')
        ->assertMissing('@whatsapp-send-dialog');

    expect($session->fresh()->state)->toBe(SessionState::Cancelled);
    Queue::assertNothingPushed();
});
