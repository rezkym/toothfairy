<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * QUEUE-03, QUEUE-09, LIVE-02/04/06, TC-21 (bagian browser), TC-31 (bagian browser), 06-testing-pola-browser.md §Polling di Browser "Polling tidak memindah
 * fokus/scroll"; pemasangan MT-T5.5-02 [D-158]. Perubahan dibuat langsung di database saat halaman terbuka, lalu
 * assertion Pest Browser (diulang otomatis, batas 5 dtk > satu siklus 2 dtk) menunggu nilai baru tampil. Tanpa reload
 * dibuktikan dengan penanda `window.__queuePollingMark` yang tetap ada. Dua perubahan berturut-turut yang masing-masing
 * ditunggu = ≥ 2 siklus polling (tanpa `->wait()`, 06-testing-pola-browser.md §Penantian: tanpa jeda tetap [D-111]). Isi JSON endpoint sudah dibuktikan Feature
 * (`Feature/Polling/*`), hook dan komponen oleh Vitest; di sini hanya integrasi di halaman nyata. Waktu nyata (browser
 * tidak memakai travelTo).
 */
const POLLING_MARK_SET = '() => { window.__queuePollingMark = "tetap"; return true; }';
const POLLING_MARK = 'window.__queuePollingMark ?? null';
const POLLING_FRESH = '[data-test="freshness-indicator"][data-state="fresh"]';

/** Sesi hari ini (lokal cabang WIB) yang sedang berjalan: mulai ≤ 30 menit lalu tetapi tidak sebelum 00.00 lokal. */
function pollingSessionToday(DoctorBranch $practice, int $capacity = 10): AppointmentSession
{
    $startOfDay = CarbonImmutable::now('Asia/Jakarta')->startOfDay()->utc();
    $startsAt = CarbonImmutable::now('UTC')->subMinutes(30)->startOfMinute()->max($startOfDay);

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => $capacity,
    ]);
}

/** Sesi esok hari lokal cabang pukul 08.00, kapasitas 5. */
function pollingSessionTomorrow(DoctorBranch $practice): AppointmentSession
{
    $startsAt = CarbonImmutable::parse(CarbonImmutable::now('Asia/Jakarta')->addDay()->format('Y-m-d').' 08:00', 'Asia/Jakarta')->utc();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
    ]);
}

function pollingPractice(?int $doctorId = null): DoctorBranch
{
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);

    return DoctorBranch::factory()->create([
        'doctor_id' => $doctorId ?? Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya'])->id,
        'branch_id' => $branch->id,
    ]);
}

/** Pendaftaran `$status` bernomor `$number` untuk pasien baru bernama `$name` (akun lain) atau `$patient`. */
function pollingRow(AppointmentSession $session, AppointmentStatus $status, int $number, string|Patient $patient): Appointment
{
    $patient = is_string($patient) ? Patient::factory()->create(['name' => $patient]) : $patient;

    return Appointment::factory()->registered()->create([
        'patient_id' => $patient->id, 'created_by_user_id' => $patient->account_user_id ?? User::factory()->create()->id,
        'appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
    ]);
}

/** Pendaftaran menjadi "Sedang Diperiksa" + pointer sesi (D-147), versi antrean naik seperti aksi server. */
function pollingStartService(Appointment $appointment): void
{
    $appointment->update(['status' => AppointmentStatus::InService, 'checked_in_at' => $appointment->checked_in_at ?? now()]);
    $appointment->session->update(['current_appointment_id' => $appointment->id]);
    $appointment->session->increment('queue_version');
}

function pollingSetStatus(Appointment $appointment, AppointmentStatus $status): void
{
    $appointment->update(['status' => $status, 'checked_in_at' => $appointment->checked_in_at ?? now()]);
    $appointment->session->increment('queue_version');
}

/** Pemilik akun pasien "Budi Pemilik" + anak "Dodi Pemilik", sudah login. */
function pollingPatientOwner(): array
{
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    test()->actingAs($owner);
    $child = Patient::factory()->create(['account_user_id' => $owner->id, 'name' => 'Dodi Pemilik']);

    return [$owner, $child];
}

/**
 * Elemen fokus + posisinya di layar. "Tidak memindah scroll" (02-architecture.md §Polling) diukur sebagai posisi elemen fokus di viewport
 * yang tetap: bila isi di atasnya berubah tinggi, scroll anchoring browser boleh menggeser `scrollY` justru agar
 * elemen itu tidak melompat [D-158].
 */
function pollingFocusState(): string
{
    return '() => ({ focus: document.activeElement?.dataset.test ?? document.activeElement?.tagName, top: Math.round(document.activeElement.getBoundingClientRect().top) })';
}

it('D-158, keputusan user 23 Nov 2026: posisi tabel antrean tidak bergeser saat polling memunculkan/menghilangkan alasan "Panggil berikutnya" dan tombol "Atur urutan" (390/768/1440)', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    test()->actingAs($staff);
    $session = pollingSessionToday(pollingPractice($staff->doctor->id));
    $cici = pollingRow($session, AppointmentStatus::Waiting, 1, 'Cici Rahma');
    pollingRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso');
    $tableTop = '() => Math.round(document.querySelector(\'[data-test="queue-table"]\').getBoundingClientRect().top + scrollY)';
    $page = visit('/staff/queue');
    $expected = [];

    foreach ([390, 768, 1440] as $width) {
        // Siapkan keadaan awal: Cici menunggu, tanpa alasan, tombol "Atur urutan" ada.
        $cici->update(['status' => AppointmentStatus::Waiting]);
        $session->update(['current_appointment_id' => null]);
        $session->increment('queue_version');
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent(POLLING_FRESH)
            ->assertMissing('@queue-call-next-reason')->assertPresent('@queue-reorder-start');
        $expected[$width] = $page->script($tableTop);

        // Siklus 1: Cici dipanggil petugas lain → alasan muncul (dan "Atur urutan" menghilang).
        pollingStartService($cici);
        $page->assertPresent('@queue-call-next-reason');
        expect($page->script($tableTop))->toBe($expected[$width], "lebar {$width}: alasan muncul");

        // Siklus 2: Cici selesai → alasan hilang lagi.
        $cici->update(['status' => AppointmentStatus::Completed]);
        $session->update(['current_appointment_id' => null]);
        $session->increment('queue_version');
        $page->assertMissing('@queue-call-next-reason');
        expect($page->script($tableTop))->toBe($expected[$width], "lebar {$width}: alasan hilang");
    }
});

it('TC-21, TC-31, QUEUE-09, 06-testing-pola-browser.md §Polling di Browser [D-158]: antrean petugas — nomor dilayani, status, dan kartu angka berubah tanpa reload; fokus dan scroll tetap setelah ≥ 2 siklus', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    test()->actingAs($staff);
    $session = pollingSessionToday(pollingPractice($staff->doctor->id));
    $cici = pollingRow($session, AppointmentStatus::Waiting, 1, 'Cici Rahma');
    $budi = pollingRow($session, AppointmentStatus::Registered, 2, 'Budi Santoso');

    $page = visit('/staff/queue')->resize(390, 700)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('@now-serving-value', '—')
        ->assertPresent(POLLING_FRESH)
        ->assertSeeIn(POLLING_FRESH, 'Diperbarui');
    $page->script(POLLING_MARK_SET);
    $page->script("() => { const menu = document.querySelector('[data-test=\"queue-menu-{$budi->id}\"]'); menu.scrollIntoView({ block: 'center' }); menu.focus(); }");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $before = $page->script(pollingFocusState());

    // Siklus 1: petugas lain memanggil Cici.
    pollingStartService($cici);
    $page->assertSeeIn('@now-serving-value', '1')
        ->assertSeeIn("@queue-row-{$cici->id}", 'Sedang Diperiksa')
        ->assertSeeIn('@queue-count-waiting-value', '0');

    // Siklus 2: Budi check-in di meja lain.
    pollingSetStatus($budi, AppointmentStatus::Waiting);
    $page->assertSeeIn("@queue-row-{$budi->id}", 'Menunggu')
        ->assertSeeIn('@queue-count-waiting-value', '1')
        ->assertSeeIn('@queue-count-registered-value', '0')
        ->assertScript(POLLING_MARK, 'tetap')
        ->assertNoJavaScriptErrors();

    expect($page->script(pollingFocusState()))->toBe($before)
        ->and($before['focus'])->toBe("queue-menu-{$budi->id}")
        // Petugas: tabel berubah tiap 2 dtk, jadi tanpa live region (design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis, D-158 butir 6).
        ->and($page->script('() => document.querySelectorAll("main [aria-live]").length'))->toBe(0);
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-154, D-158 butir 4: mode "Atur urutan" tidak dibuang polling — urutan yang disusun dan fokus tetap, header tetap diperbarui', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    test()->actingAs($staff);
    $session = pollingSessionToday(pollingPractice($staff->doctor->id));
    $ani = pollingRow($session, AppointmentStatus::Waiting, 1, 'Ani Lestari');
    $budi = pollingRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso');
    $cici = pollingRow($session, AppointmentStatus::Waiting, 3, 'Cici Rahma');

    $page = visit('/staff/queue')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent(POLLING_FRESH);
    $page->script(POLLING_MARK_SET);
    $page->click('@queue-reorder-start')
        ->assertPresent('@queue-reorder-panel')
        ->click("@reorder-down-{$ani->id}")
        ->assertScript('document.activeElement.dataset.test', "reorder-down-{$ani->id}");
    $order = '() => [...document.querySelectorAll(\'[data-test="queue-reorder-panel"] li\')].map((li) => li.dataset.test)';
    $expected = ["reorder-row-{$budi->id}", "reorder-row-{$ani->id}", "reorder-row-{$cici->id}"];
    expect($page->script($order))->toBe($expected);

    // Dua siklus: Cici dipanggil petugas lain, lalu pasien baru terdaftar.
    pollingStartService($cici);
    $page->assertSeeIn('@now-serving-value', '3');
    pollingRow($session, AppointmentStatus::Registered, 4, 'Dodi Pratama');
    $page->assertSeeIn('@queue-count-registered-value', '1')
        ->assertPresent('@queue-reorder-panel')
        ->assertScript('document.activeElement.dataset.test', "reorder-down-{$ani->id}")
        ->assertScript(POLLING_MARK, 'tetap');

    expect($page->script($order))->toBe($expected);
});

it('QUEUE-03, QUEUE-09, domains/04-booking/ui.md §2.2 dan domains/05-queue/ui.md §3 [D-158]: Beranda — kartu "Antrean hari ini" berlatar pink, Nomor Anda + Sedang dilayani berubah tanpa reload, tanpa identitas pasien lain, fokus tetap', function () {
    [, $child] = pollingPatientOwner();
    $session = pollingSessionToday(pollingPractice());
    $other = pollingRow($session, AppointmentStatus::InService, 4, 'Pasien Lain Rahasia');
    $session->update(['current_appointment_id' => $other->id]);
    $next = pollingRow($session, AppointmentStatus::Waiting, 5, 'Pasien Kedua Rahasia');
    $own = pollingRow($session, AppointmentStatus::Registered, 7, $child);
    $card = "[data-test=\"queue-today-card-{$own->id}\"]";

    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('@queue-today', 'Antrean hari ini')
        ->assertSeeIn($card, 'Dodi Pemilik')
        ->assertSeeIn($card, 'Nomor Anda')
        ->assertSeeIn("@queue-today-number-{$own->id}", '7')
        ->assertSeeIn($card, 'Sedang dilayani')
        ->assertSeeIn("@queue-today-serving-{$own->id}", '4')
        ->assertSeeIn($card, 'Terdaftar')
        ->assertPresent($card.' '.POLLING_FRESH)
        ->assertAttribute("@queue-today-serving-{$own->id}", 'aria-live', 'polite')
        ->assertDontSee('Pasien Lain Rahasia')
        ->assertDontSee('Pasien Kedua Rahasia');
    $page->script(POLLING_MARK_SET);

    // Kartu antrean paling atas setelah sapaan, sebelum "Pendaftaran mendatang" (domains/04-booking/ui.md §2.2).
    expect($page->script('() => document.querySelector(\'[data-test="queue-today"]\').compareDocumentPosition(document.querySelector(\'[data-test="upcoming-appointments"]\')) & Node.DOCUMENT_POSITION_FOLLOWING'))
        ->toBeGreaterThan(0)
        ->and($page->script("() => getComputedStyle(document.querySelector('{$card}')).backgroundColor"))
        ->toBe($page->script("() => { const probe = document.createElement('div'); probe.style.backgroundColor = 'var(--brand-pink-soft)'; document.body.append(probe); const value = getComputedStyle(probe).backgroundColor; probe.remove(); return value; }"))
        ->and($page->script("() => { const style = getComputedStyle(document.querySelector('[data-test=\"queue-today-serving-{$own->id}\"]')); return [style.fontSize, style.fontWeight, style.fontVariantNumeric]; }"))
        ->toBe(['32px', '700', 'tabular-nums']);

    $page->script('() => document.querySelector(\'[data-test="patient-home-register"]\').focus()');
    $before = $page->script(pollingFocusState());

    // Siklus 1: pasien 4 selesai, pasien 5 dipanggil. Siklus 2: anak check-in.
    $other->update(['status' => AppointmentStatus::Completed]);
    pollingStartService($next);
    $page->assertSeeIn("@queue-today-serving-{$own->id}", '5');
    pollingSetStatus($own, AppointmentStatus::Waiting);
    $page->assertSeeIn($card, 'Menunggu')
        ->assertScript(POLLING_MARK, 'tetap')
        ->assertDontSee('Pasien Kedua Rahasia');

    expect($page->script(pollingFocusState()))->toBe($before)->and($before['focus'])->toBe('patient-home-register');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('QUEUE-09, domains/04-booking/ui.md §2.3 [D-158]: detail pendaftaran hari ini — blok antrean ter-poll + badge header ikut status terbaru tanpa reload; pendaftaran hari lain tanpa blok', function () {
    [, $child] = pollingPatientOwner();
    $practice = pollingPractice();
    $session = pollingSessionToday($practice);
    $own = pollingRow($session, AppointmentStatus::Registered, 3, $child);
    $later = pollingRow(pollingSessionTomorrow($practice), AppointmentStatus::Registered, 1, $child);

    $page = visit("/appointments/{$own->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('@queue-today', 'Antrean hari ini')
        ->assertSeeIn("@queue-today-number-{$own->id}", '3')
        ->assertSeeIn("@queue-today-serving-{$own->id}", '—')
        ->assertPresent('[data-test="queue-today"] '.POLLING_FRESH)
        ->assertSeeIn('@appointment-detail-header', 'Terdaftar');
    $page->script(POLLING_MARK_SET);

    pollingSetStatus($own, AppointmentStatus::Waiting);
    $page->assertSeeIn('@appointment-detail-header', 'Menunggu');
    pollingStartService($own);
    $page->assertSeeIn("@queue-today-serving-{$own->id}", '3')
        ->assertSeeIn('@appointment-detail-header', 'Sedang Diperiksa')
        ->assertScript(POLLING_MARK, 'tetap');

    visit("/appointments/{$later->id}")->assertNoJavaScriptErrors()
        ->assertPresent('@appointment-detail-header')
        ->assertMissing('@queue-today');
});

it('LIVE-02, BOOK-04, domains/04-booking/ui.md §2.1 dan §3.1 [D-158]: booking — sisa kuota kartu terpilih ter-poll + diumumkan, fokus tetap pada kartu, penuh menonaktifkan Daftar', function () {
    pollingPatientOwner();
    $session = pollingSessionTomorrow(pollingPractice());
    pollingRow($session, AppointmentStatus::Registered, 1, 'Pasien Satu');
    pollingRow($session, AppointmentStatus::Registered, 2, 'Pasien Dua');
    $card = "@session-card-{$session->id}";

    $page = visit('/booking?date='.CarbonImmutable::now('Asia/Jakarta')->addDay()->format('Y-m-d'))
        ->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn($card, '3 dari 5')
        ->click($card)
        ->assertPresent('[data-test="selected-session-live"] '.POLLING_FRESH)
        ->assertAttribute('@selected-session-announcement', 'aria-live', 'polite');
    $page->script(POLLING_MARK_SET);
    $page->script("() => document.querySelector('[data-test=\"session-card-{$session->id}\"]').focus()");
    $before = $page->script(pollingFocusState());

    // Siklus 1: pendaftar lain → sisa 2, diumumkan. Siklus 2: sisa 1 → alert warning yang sudah ada.
    pollingRow($session, AppointmentStatus::PendingApproval, 3, 'Pasien Tiga');
    $page->assertSeeIn($card, '2 dari 5')
        ->assertSeeIn('@selected-session-announcement', 'Sisa kuota sekarang 2');
    pollingRow($session, AppointmentStatus::PendingApproval, 4, 'Pasien Empat');
    $page->assertSeeIn($card, '1 dari 5')
        ->assertSeeIn('@booking-alert', 'Kuota tinggal 1. Segera kirim pendaftaran.');

    expect($page->script(pollingFocusState()))->toBe($before);

    // Penuh saat sedang mengisi (BOOK-04): kartu "Penuh", Daftar nonaktif beralasan; server tetap memutuskan.
    pollingRow($session, AppointmentStatus::PendingApproval, 5, 'Pasien Lima');
    $page->assertSeeIn($card, '0 dari 5')
        ->assertSeeIn($card, 'Penuh')
        ->assertScript("document.querySelector('[data-test=\"booking-submit\"]').disabled", true)
        ->assertSeeIn('@booking-submit-reason', 'Pilih sesi lain atau ganti pasien dulu')
        ->assertScript(POLLING_MARK, 'tetap');

    // Kartu yang tidak terpilih tidak di-poll dan tidak punya indikator (domains/04-booking/ui.md §2.1).
    expect($page->script('() => document.querySelectorAll(\'[data-test="freshness-indicator"]\').length'))->toBe(1);
});

it('domains/03-schedule-sessions/ui.md §2, DL-43 [D-158 butir 2]: jadwal publik — sisa kuota tiap kartu ter-poll untuk tamu tanpa reload, tanpa live region', function () {
    $practice = pollingPractice();
    $session = pollingSessionTomorrow($practice);
    pollingRow($session, AppointmentStatus::Registered, 1, 'Pasien Satu');

    $page = visit('/jadwal?date='.CarbonImmutable::now('Asia/Jakarta')->addDay()->format('Y-m-d'))
        ->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn("@session-card-{$session->id}", '4 dari 5')
        ->assertPresent("[data-test=\"session-card-{$session->id}\"] ".POLLING_FRESH);
    $page->script(POLLING_MARK_SET);

    pollingRow($session, AppointmentStatus::PendingApproval, 2, 'Pasien Dua');
    $page->assertSeeIn("@session-card-{$session->id}", '3 dari 5');
    pollingRow($session, AppointmentStatus::PendingApproval, 3, 'Pasien Tiga');
    $page->assertSeeIn("@session-card-{$session->id}", '2 dari 5')
        ->assertScript(POLLING_MARK, 'tetap')
        ->assertDontSee('Pasien Dua');

    expect($page->script('() => document.querySelectorAll("main [aria-live]").length'))->toBe(0);
});

it('NFR-01, design/02-design-tokens.md §11 [D-158]: kartu "Antrean hari ini" (Beranda) dan blok antrean detail tanpa scroll horizontal di 390/768/1440', function () {
    [, $child] = pollingPatientOwner();
    $session = pollingSessionToday(pollingPractice());
    $own = pollingRow($session, AppointmentStatus::Registered, 12, $child);

    foreach (['/dashboard', "/appointments/{$own->id}"] as $path) {
        $page = visit($path);

        foreach ([390, 768, 1440] as $width) {
            $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
                ->assertPresent('[data-test="queue-today"] '.POLLING_FRESH);

            expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}, {$path}")
                ->and($page->script("() => { const number = document.querySelector('[data-test=\"queue-today-number-{$own->id}\"]').getBoundingClientRect(); const card = document.querySelector('[data-test=\"queue-today-card-{$own->id}\"]').getBoundingClientRect(); return number.right <= card.right && number.left >= card.left; }"))
                ->toBeTrue("lebar {$width}, {$path}: angka di dalam kartu");
        }
    }
});

// Jadwal mundur (PK-30, D-715, D-716; domains/05-queue/ui.md §4 dan §5, domains/05-queue/spec.md §Jadwal mundur di antrean, 04-security-privacy.md §Privasi).
const POLLING_DELAY_NOTE = 'Catatan internal rahasia petugas';

/** Pasang tanda langsung di database seperti petugas lain; versi antrean naik supaya polling membawanya (domains/05-queue/backend.md §5). */
function pollingMarkDelay(AppointmentSession $session, int $minutes = 40): void
{
    $session->forceFill([
        'delay_minutes' => $minutes, 'delay_reason' => SessionDelayReason::Other, 'delay_note' => POLLING_DELAY_NOTE,
        'delay_set_by_user_id' => User::factory()->create(['name' => 'Rina Pemasang'])->id, 'delay_set_at' => now(),
    ])->save();
    $session->increment('queue_version');
}

function pollingClearDelay(AppointmentSession $session): void
{
    $session->forceFill(array_fill_keys(AppointmentSession::DELAY_COLUMNS, null))->save();
    $session->increment('queue_version');
}

it('D-715, domains/05-queue/ui.md §2 dan §5, design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: tanda yang dipasang pengguna lain muncul lalu hilang tanpa memuat ulang; fokus tetap, tanpa live region, dan tidak menyisakan ruang kosong', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    test()->actingAs($staff);
    $session = pollingSessionToday(pollingPractice($staff->doctor->id));
    pollingRow($session, AppointmentStatus::Waiting, 1, 'Cici Rahma');
    $budi = pollingRow($session, AppointmentStatus::Registered, 2, 'Budi Santoso');
    $tableTop = '() => Math.round(document.querySelector(\'[data-test="queue-table"]\').getBoundingClientRect().top + scrollY)';

    $page = visit('/staff/queue')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertPresent(POLLING_FRESH)->assertPresent('@queue-delay-open')->assertMissing('@queue-delay-bar');
    $page->script(POLLING_MARK_SET);
    $page->script("() => document.querySelector('[data-test=\"queue-menu-{$budi->id}\"]').focus()");
    $expectedTop = $page->script($tableTop);
    $scrollBefore = $page->script('() => scrollY');

    // Siklus 1: pengguna lain memasang tanda.
    pollingMarkDelay($session);
    $page->assertSeeIn('@queue-delay-badge', 'Jadwal mundur sekitar 40 menit')
        ->assertSeeIn('@queue-delay-reason', 'Lainnya: '.POLLING_DELAY_NOTE)
        ->assertSeeIn('@queue-delay-set-by', 'Dipasang Rina Pemasang')
        ->assertMissing('@queue-delay-open')
        ->assertPresent('@queue-delay-edit')
        ->assertScript(POLLING_MARK, 'tetap');
    expect($page->script('() => document.activeElement.dataset.test'))->toBe("queue-menu-{$budi->id}")
        ->and($page->script('() => scrollY'))->toBe($scrollBefore)
        ->and($page->script('() => document.querySelectorAll("main [aria-live]").length'))->toBe(0);

    // Siklus 2: pengguna lain menghapusnya; baris hilang dan tabel kembali ke tempat semula.
    pollingClearDelay($session);
    $page->assertMissing('@queue-delay-bar')->assertPresent('@queue-delay-open')
        ->assertScript(POLLING_MARK, 'tetap')->assertNoJavaScriptErrors();
    expect($page->script('() => document.activeElement.dataset.test'))->toBe("queue-menu-{$budi->id}")
        ->and($page->script($tableTop))->toBe($expectedTop)
        ->and($page->script('() => scrollY'))->toBe($scrollBefore);
});

it('D-715, D-158, domains/05-queue/ui.md §2: posisi tabel antrean tidak bergeser saat polling mengganti alasan "Panggil berikutnya" dan alasan "Jadwal mundur"; ruang keterangan memuat kedua alasan sekaligus (390/768/1440)', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    test()->actingAs($staff);
    $session = pollingSessionToday(pollingPractice($staff->doctor->id));
    $cici = pollingRow($session, AppointmentStatus::Waiting, 1, 'Cici Rahma');
    $budi = pollingRow($session, AppointmentStatus::Registered, 2, 'Budi Santoso');
    $tableTop = '() => Math.round(document.querySelector(\'[data-test="queue-table"]\').getBoundingClientRect().top + scrollY)';
    // Baris teks alasan yang tampil dan tinggi ruang keterangan (kelas `min-h-[3lh]`): semua alasan yang bisa tampil bersamaan harus muat di ruang itu.
    $slot = <<<'JS'
        () => {
            const reasons = ['queue-call-next-reason', 'queue-delay-blocked-reason'].map((id) => document.querySelector('[data-test="' + id + '"]')).filter((el) => el !== null);
            const lines = reasons.reduce((sum, el) => sum + Math.round(el.getBoundingClientRect().height / parseFloat(getComputedStyle(el).lineHeight)), 0);
            const container = (reasons[0] ?? document.querySelector('[data-test="queue-call-next"]')).closest('div');

            return { lines, fits: container.scrollHeight <= container.clientHeight + 1, reasons: reasons.length };
        }
        JS;
    $page = visit('/staff/queue');

    foreach ([390, 768, 1440] as $width) {
        // Keadaan 1: Cici menunggu, tanpa alasan apa pun.
        $cici->update(['status' => AppointmentStatus::Waiting]);
        $budi->update(['status' => AppointmentStatus::Registered]);
        $session->update(['current_appointment_id' => null]);
        $session->increment('queue_version');
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent(POLLING_FRESH)
            ->assertMissing('@queue-call-next-reason')->assertMissing('@queue-delay-blocked-reason');
        $expected = $page->script($tableTop);

        // Keadaan 2: Cici dipanggil → alasan "Panggil berikutnya".
        pollingStartService($cici);
        $page->assertPresent('@queue-call-next-reason');
        expect($page->script($tableTop))->toBe($expected, "lebar {$width}: alasan Panggil berikutnya muncul");

        // Keadaan 3: semua pasien selesai → alasan "Panggil berikutnya" berganti dan alasan "Jadwal mundur" muncul bersamaan.
        $cici->update(['status' => AppointmentStatus::Completed]);
        pollingSetStatus($budi, AppointmentStatus::Completed);
        $session->update(['current_appointment_id' => null]);
        $session->increment('queue_version');
        $page->assertSeeIn('@queue-delay-blocked-reason', 'Belum ada pasien di sesi ini.');
        $state = $page->script($slot);
        expect($page->script($tableTop))->toBe($expected, "lebar {$width}: kedua alasan tampil")
            ->and($state['fits'])->toBeTrue("lebar {$width}: ruang keterangan memuat kedua alasan")
            ->and($state['lines'])->toBeLessThanOrEqual(3, "lebar {$width}: alasan paling banyak 3 baris ({$state['lines']} baris)");
    }
});

it('D-524, D-703, D-716, 04-security-privacy.md §Privasi, domains/05-queue/ui.md §4: Beranda pasien menampilkan kalimat jadwal mundur lewat polling tanpa memuat ulang; alasan, catatan, dan nama pemasang tidak ada di halaman (satu nilai per pemeriksaan)', function () {
    [, $child] = pollingPatientOwner();
    $session = pollingSessionToday(pollingPractice());
    $other = pollingRow($session, AppointmentStatus::InService, 4, 'Pasien Lain Rahasia');
    $session->update(['current_appointment_id' => $other->id]);
    $own = pollingRow($session, AppointmentStatus::Registered, 7, $child);
    $card = "[data-test=\"queue-today-card-{$own->id}\"]";

    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertPresent($card.' '.POLLING_FRESH)->assertMissing("@queue-today-delay-{$own->id}");
    $page->script(POLLING_MARK_SET);

    pollingMarkDelay($session);
    $page->assertSeeIn("@queue-today-delay-{$own->id}", 'Pelayanan diperkirakan mundur sekitar 40 menit. Terima kasih atas kesabaran Anda.')
        ->assertScript(POLLING_MARK, 'tetap')
        ->assertSeeIn("@queue-today-serving-{$own->id}", '4');

    // Alasan, catatan, nama pemasang, dan pasien lain tidak pernah sampai ke halaman pasien: satu nilai per asersi.
    $page->assertDontSee('Lainnya')
        ->assertDontSee(POLLING_DELAY_NOTE)
        ->assertDontSee('Rina Pemasang')
        ->assertDontSee('Dokter terlambat datang')
        ->assertDontSee('Pasien Lain Rahasia');
    expect($page->script("() => document.querySelector('[data-test=\"queue-today-delay-{$own->id}\"]').closest('[aria-live]')"))->toBeNull();

    pollingClearDelay($session);
    $page->assertMissing("@queue-today-delay-{$own->id}")->assertScript(POLLING_MARK, 'tetap');
});
