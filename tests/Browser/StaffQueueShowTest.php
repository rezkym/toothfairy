<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * QUEUE-01, QUEUE-03 (sisi petugas), QUEUE-04, QUEUE-10; halaman `staff/queue/show` (design/06 §4, design/04 §3 kartu
 * angka, §5.1, §7.1, §7.3, §9.4, §10; design/03 §2.1/§5/§6; design/07 §2–§5; teks dan pola D-149). Props, izin, dan
 * aksi server sudah dibuktikan `Feature/Queue/QueuePageTest` dan `QueueActionHttpTest` (D-148); komponen oleh Vitest
 * (`queue-table.test.tsx`, `now-serving-number.test.tsx`, `app-sidebar.test.tsx`). Di sini hanya yang butuh browser:
 * judul, header, isi zona cabang, alur aksi + toast + fokus, alert galat 422, pemilih sesi, state kosong, menu "Lihat
 * detail", keyboard D-114. K1 390/768/1440 ada di `ResponsiveLayoutTest`. Polling (T5.5) belum ada. Dialog Tidak Hadir,
 * Pulihkan, dan mode "Atur urutan" (MT-T5.3-03, D-152/D-153/D-154) diuji di bagian akhir file ini, termasuk K1-nya; isi
 * komponennya oleh Vitest (`mark-no-show-dialog`, `restore-to-queue-dialog`, `queue-reorder-panel`, `queue-table`).
 * Waktu nyata: browser tidak memakai travelTo.
 */
const QUEUE_HEADER = '[data-test="queue-header"]';
const QUEUE_ERROR = '[data-test="queue-error"]';
const QUEUE_ANOTHER_IN_SERVICE = 'Pasien nomor 1 masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.';

/** Dokter "drg. Rina Wijaya" berpraktik di "Cabang Utama" (WIB), masuk sebagai petugas; mengembalikan praktiknya. */
function queueFixture(): DoctorBranch
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $staff->doctor->update(['display_name' => 'drg. Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($staff);

    return $practice;
}

/** Sesi yang sedang berjalan: mulai `$minutesAgo` menit lalu, tiga jam. */
function queueSession(DoctorBranch $practice, int $minutesAgo = 30): AppointmentSession
{
    $startsAt = CarbonImmutable::now('UTC')->subMinutes($minutesAgo)->startOfMinute();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(3), 'capacity' => 10,
    ]);
}

/** Baris antrean pasien `$name`; `in_service` sekaligus membuat kunjungan dan pointer sesi (D-147). */
function queueRow(AppointmentSession $session, AppointmentStatus $status, int $number, string $name, array $attributes = []): Appointment
{
    $appointment = Appointment::factory()->registered()->create([
        'patient_id' => Patient::factory()->create(['name' => $name, 'medical_record_number' => sprintf('RM-2036-%05d', 70000 + $number)])->id,
        'appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
        ...$attributes,
    ]);
    if ($status === AppointmentStatus::InService) {
        Visit::factory()->create([
            'appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id,
            'doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id, 'started_at' => now(), 'finished_at' => null,
        ]);
        $session->update(['current_appointment_id' => $appointment->id]);
    }

    return $appointment;
}

/** Jam `HH.mm` di zona cabang (design/07 §3). */
function queueClock(CarbonImmutable|string $utc): string
{
    return CarbonImmutable::parse($utc, 'UTC')->setTimezone('Asia/Jakarta')->format('H.i');
}

function queueRange(AppointmentSession $session): string
{
    return queueClock($session->starts_at->toImmutable()).'–'.queueClock($session->ends_at->toImmutable()).' WIB';
}

function queuePage(string $query = '', int $width = 1440): mixed
{
    return visit('/staff/queue'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('QUEUE-01, design/06 §4 [D-148, D-149]: judul, header sesi, Sedang dilayani, kartu angka, tabel berurutan, Panggil berikutnya nonaktif beralasan, menu Antrean aktif', function () {
    $session = queueSession(queueFixture());
    $approvedAt = CarbonImmutable::now('UTC')->subMinutes(50)->startOfMinute();
    $checkedInAt = CarbonImmutable::now('UTC')->subMinutes(20)->startOfMinute();
    $cici = queueRow($session, AppointmentStatus::InService, 1, 'Cici Rahma');
    $budi = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => $checkedInAt]);
    $ani = queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari', ['approved_at' => $approvedAt, 'checked_in_at' => null]);
    $dodi = queueRow($session, AppointmentStatus::Late, 4, 'Dodi Pratama');
    $eka = queueRow($session, AppointmentStatus::Completed, 5, 'Eka Putri');
    $dateText = $session->starts_at->toImmutable()->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('l, j F Y');

    $page = queuePage()
        ->assertTitleContains('Antrean')
        ->assertScript("document.querySelector('main h1').textContent", 'Antrean')
        ->assertSeeIn(QUEUE_HEADER, 'drg. Rina Wijaya · Cabang Utama')
        ->assertSeeIn('@queue-session-meta', $dateText.' · '.queueRange($session))
        ->assertSeeIn('@now-serving', 'Sedang dilayani')
        ->assertSeeIn('@now-serving-value', '1')
        ->assertSeeIn('@queue-count-registered', 'Terdaftar')
        ->assertSeeIn('@queue-count-registered-value', '1')
        ->assertSeeIn('@queue-count-waiting', 'Menunggu')
        ->assertSeeIn('@queue-count-waiting-value', '1')
        ->assertSeeIn('@queue-count-late', 'Terlambat')
        ->assertSeeIn('@queue-count-late-value', '1')
        ->assertSeeIn('@queue-count-completed', 'Selesai')
        ->assertSeeIn('@queue-count-completed-value', '1')
        ->assertSeeIn("@queue-row-{$cici->id}", 'Sedang Diperiksa')
        ->assertSeeIn("@queue-row-{$ani->id}", 'No. RM RM-2036-70003')
        ->assertSeeIn("@queue-time-{$budi->id}", 'Check-in '.queueClock($checkedInAt).' WIB')
        ->assertSeeIn("@queue-time-{$ani->id}", 'Disetujui '.queueClock($approvedAt).' WIB')
        ->assertSeeIn("@queue-action-{$cici->id}", 'Selesai')
        ->assertSeeIn("@queue-action-{$ani->id}", 'Check-in')
        ->assertSeeIn("@queue-action-{$dodi->id}", 'Check-in')
        ->assertMissing("@queue-action-{$budi->id}")
        ->assertMissing("@queue-action-{$eka->id}")
        ->assertSeeIn('@queue-call-next', 'Panggil berikutnya')
        ->assertAttribute('@queue-call-next', 'disabled', '')
        ->assertSeeIn('@queue-call-next-reason', QUEUE_ANOTHER_IN_SERVICE)
        ->assertAttribute('@queue-call-next', 'aria-describedby', 'queue-call-next-reason')
        ->assertAttribute('[data-test="nav-queue"]', 'data-active', 'true');

    expect($page->script('() => [...document.querySelectorAll(\'[data-test="queue-table"] tbody tr\')].map((tr) => tr.dataset.test)'))
        ->toBe(["queue-row-{$cici->id}", "queue-row-{$budi->id}", "queue-row-{$ani->id}", "queue-row-{$dodi->id}", "queue-row-{$eka->id}"])
        ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1)
        // Satu tombol utama per layar (design/04 §1): hanya "Panggil berikutnya"; aksi baris outline.
        ->and($page->script('() => [...document.querySelectorAll("main button")].filter((b) => b.className.includes("bg-primary-gradient ")).map((b) => b.textContent)'))
        ->toBe(['Panggil berikutnya'])
        // Pemilih sesi hanya bila > 1 sesi (D-148).
        ->and($page->script('() => document.querySelector(\'[data-test="queue-session-picker"]\') === null'))->toBeTrue();
});

it('QUEUE-01/04/10, D-148, D-149 butir 7/10, D-114: check-in, selesai, lalu Panggil berikutnya lewat keyboard — toast, status, angka, dan fokus', function () {
    $session = queueSession(queueFixture());
    $cici = queueRow($session, AppointmentStatus::InService, 1, 'Cici Rahma');
    $budi = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);
    $ani = queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');

    $page = queuePage();
    $page->script("() => document.querySelector('[data-test=\"queue-action-{$ani->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    // Check-in: tombol baris hilang (masih ada in_service → tanpa Panggil) → fokus ke menu baris itu.
    $page->keys("@queue-action-{$ani->id}", ['Enter'])
        ->assertSeeIn('[data-sonner-toast]', 'Pasien Ani Lestari (nomor 3) sudah check-in.')
        ->assertSeeIn("@queue-row-{$ani->id}", 'Menunggu')
        ->assertMissing("@queue-action-{$ani->id}")
        ->assertScript('document.activeElement.dataset.test', "queue-menu-{$ani->id}")
        ->assertSeeIn('@queue-count-waiting-value', '2');

    // Selesai: angka "Sedang dilayani" kosong, Panggil berikutnya aktif, fokus ke menu baris yang selesai.
    $page->keys("@queue-action-{$cici->id}", ['Enter'])
        ->assertSeeIn('[data-sonner-toast]', 'Pemeriksaan pasien Cici Rahma (nomor 1) selesai.')
        ->assertSeeIn("@queue-row-{$cici->id}", 'Selesai')
        ->assertSeeIn('@now-serving-value', '—')
        ->assertScript('document.activeElement.dataset.test', "queue-menu-{$cici->id}")
        ->assertScript('document.querySelector(\'[data-test="queue-call-next"]\').disabled', false)
        ->assertMissing('@queue-call-next-reason');

    // Panggil berikutnya: waiting dengan sort_order terkecil (Budi) → fokus ke "Selesaikan pemeriksaan Budi Santoso".
    $page->script('() => document.querySelector(\'[data-test="queue-call-next"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@queue-call-next', ['Enter'])
        ->assertSeeIn('[data-sonner-toast]', 'Memanggil pasien Budi Santoso (nomor 2).')
        ->assertSeeIn('@now-serving-value', '2')
        ->assertSeeIn("@queue-row-{$budi->id}", 'Sedang Diperiksa')
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Selesaikan pemeriksaan Budi Santoso')
        ->assertSeeIn('@queue-call-next-reason', 'Pasien nomor 2 masih diperiksa.');

    expect($ani->refresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($cici->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($budi->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($session->refresh()->current_appointment_id)->toBe($budi->id);
});

it('QUEUE-04, design/04 §4/§9.4, D-149 butir 9: galat 422 tampil sebagai alert danger di atas tabel tanpa toast, hilang saat aksi berikutnya', function () {
    $session = queueSession(queueFixture());
    $budi = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);

    $page = queuePage()->assertSeeIn("@queue-action-{$budi->id}", 'Panggil');

    // Petugas lain memanggil pasien nomor 1 setelah halaman dimuat (D-147: satu in_service per sesi).
    queueRow($session, AppointmentStatus::InService, 1, 'Cici Rahma');

    $page->click("@queue-action-{$budi->id}")
        ->assertPresent(QUEUE_ERROR)
        ->assertAttribute(QUEUE_ERROR, 'role', 'alert')
        ->assertSeeIn(QUEUE_ERROR, 'Aksi antrean tidak dapat dilakukan')
        ->assertSeeIn(QUEUE_ERROR, QUEUE_ANOTHER_IN_SERVICE)
        ->assertMissing('[data-sonner-toast]');

    expect($page->script('() => document.querySelector(\'[data-test="queue-error"]\').compareDocumentPosition(document.querySelector(\'[data-test="queue-table"]\')) & Node.DOCUMENT_POSITION_FOLLOWING'))
        ->toBeGreaterThan(0)
        ->and($budi->refresh()->status)->toBe(AppointmentStatus::Waiting);

    // Aksi berikutnya (Selesai pasien nomor 1) menghapus alert.
    $cici = Appointment::query()->where('appointment_session_id', $session->id)->where('queue_number', 1)->sole();
    $page->click("@queue-action-{$cici->id}")
        ->assertSeeIn('[data-sonner-toast]', 'Pemeriksaan pasien Cici Rahma (nomor 1) selesai.')
        ->assertMissing(QUEUE_ERROR);
});

it('D-148, D-149 butir 4, design/04 §10: pemilih sesi (> 1 sesi) mengganti sesi lewat URL; sesi tanpa pendaftar menampilkan kalimat kosong dengan bingkai tetap', function () {
    $practice = queueFixture();
    $first = queueSession($practice, 30);
    $second = queueSession($practice, 20);
    queueRow($second, AppointmentStatus::Registered, 1, 'Ani Lestari');
    $option = fn (AppointmentSession $session): string => queueRange($session).' · drg. Rina Wijaya · Cabang Utama (sedang berjalan)';

    $page = queuePage()
        ->assertSeeIn('[data-test="queue-session-picker"] label', 'Sesi')
        ->assertSeeIn('#queue-session', $option($first))
        ->assertSeeIn('@queue-empty', 'Belum ada pasien terdaftar di sesi ini.')
        ->assertSeeIn('@queue-count-registered-value', '0')
        ->assertSeeIn('@now-serving-value', '—')
        ->assertSeeIn('@queue-call-next-reason', 'Belum ada pasien yang menunggu di sesi ini.');

    $page->click('#queue-session')
        ->assertSeeIn('[role="listbox"]', $option($first))
        ->click('[role="option"]:has-text("'.queueRange($second).'")')
        ->assertQueryStringHas('session_id', (string) $second->id)
        ->assertSeeIn('#queue-session', $option($second))
        ->assertSeeIn('[data-test="queue-table"]', 'Ani Lestari')
        ->assertMissing('@queue-empty')
        ->assertSeeIn('@queue-count-registered-value', '1');
});

it('D-148, D-149 butir 3, D-273, D-285: tanpa sesi hari ini — h1 Antrean, kalimat "Tidak ada sesi hari ini." di dalam tabel antrean yang tetap tampil, kartu angka 0, tanpa angka, tombol utama, dan pemilih', function () {
    queueFixture();

    $page = queuePage()
        ->assertScript("document.querySelector('main h1').textContent", 'Antrean')
        ->assertSeeIn('@queue-no-session', 'Tidak ada sesi hari ini.')
        ->assertSeeIn('@queue-count-registered-value', '0')
        ->assertSeeIn('@queue-count-completed-value', '0')
        ->assertMissing('@now-serving')
        ->assertMissing('@queue-call-next')
        ->assertMissing('@queue-session-picker')
        // D-273, D-285: Data Table selalu merender tabel; kalimat tanpa sesi tampil di satu baris isi tabel.
        ->assertPresent('[data-test="queue-table"] tbody tr [data-test="queue-no-session"]');

    expect($page->script('() => document.querySelector(\'[data-test="queue-no-session"] a\') === null'))->toBeTrue();
});

it('D-28, D-149 butir 8, design/04 §7.1: menu baris "Menu {nama}" berisi "Lihat detail" ke staff/appointments/show, bisa dengan keyboard', function () {
    $session = queueSession(queueFixture());
    $eka = queueRow($session, AppointmentStatus::Completed, 5, 'Eka Putri');

    $page = queuePage();
    $page->script("() => document.querySelector('[data-test=\"queue-menu-{$eka->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertAttribute("@queue-menu-{$eka->id}", 'aria-label', 'Menu Eka Putri');

    $page->keys("@queue-menu-{$eka->id}", ['Enter'])
        ->assertSeeIn('[role="menu"]', 'Lihat detail')
        ->click('[role="menuitem"]:has-text("Lihat detail")')
        ->assertPathIs("/staff/appointments/{$eka->id}")
        ->assertSeeIn('@queue-number-value', '5');
});

it('QUEUE-12, Q44, design/04 §7.3, D-151, D-154: baris Terlambat memuat alert rekomendasi Tidak Hadir di dalam barisnya (di bawah No. RM); baris lain tidak; tombol "Tandai Tidak Hadir" tampil (D-154)', function () {
    $session = queueSession(queueFixture());
    $late = queueRow($session, AppointmentStatus::Late, 1, 'Lina Marlina');
    $waiting = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);

    $page = queuePage();
    $page->assertSeeIn("@late-recommendation-{$late->id}", 'Belum check-in setelah batas toleransi. Tandai tidak hadir?')
        ->assertAttribute("@late-recommendation-{$late->id}", 'role', 'status')
        ->assertMissing("@late-recommendation-{$waiting->id}")
        ->assertSeeIn("@mark-no-show-{$late->id}", 'Tandai Tidak Hadir')
        ->assertScript("() => document.querySelector('[data-test=\"queue-row-{$late->id}\"]').contains(document.querySelector('[data-test=\"late-recommendation-{$late->id}\"]'))", true)
        ->assertNoJavaScriptErrors();
});

it('design/03 §6, design/04 §7.3, D-151: baris Terlambat dengan rekomendasi tanpa scroll horizontal di 390/768/1440', function () {
    $session = queueSession(queueFixture());
    $late = queueRow($session, AppointmentStatus::Late, 1, 'Lina Marlina');

    foreach ([[390, 844], [768, 1024], [1440, 900]] as [$width, $height]) {
        $page = visit('/staff/queue')->resize($width, $height)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@late-recommendation-{$late->id}", 'Tandai tidak hadir?');

        expect($page->script('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'))->toBeTrue("scroll horizontal di {$width}px");
    }
});

it('design/03 §6, design/04 §7.1a [D-265]: kolom pilih baris tidak membuat tabel antrean melebihi wadahnya di 768/1024/1440 (aksi dan menu tidak terpotong)', function () {
    $session = queueSession(queueFixture());
    queueRow($session, AppointmentStatus::InService, 1, 'Cici Rahma');
    $waiting = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);

    foreach ([768, 1024, 1440] as $width) {
        $page = visit('/staff/queue')->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("@queue-row-{$waiting->id}");

        expect($page->script('() => { const table = document.querySelector(\'[data-test="queue-table"]\'); return Math.ceil(table.getBoundingClientRect().width) <= Math.floor(table.parentElement.getBoundingClientRect().width); }'))
            ->toBeTrue("lebar {$width}: tabel tidak melebihi wadah")
            ->and($page->script('() => { const wrap = document.querySelector(\'[data-test="queue-table"]\').parentElement.getBoundingClientRect().right; return [...document.querySelectorAll(\'[data-test="queue-table"] tbody button\')].every((button) => button.getBoundingClientRect().right <= wrap); }'))
            ->toBeTrue("lebar {$width}: aksi dan menu tidak terpotong");
    }
});

/*
 * MT-T5.3-03 — dialog Tidak Hadir, Pulihkan, dan mode "Atur urutan" (QUEUE-02/05/08; design/04 §7.3, §8.1, §9.4;
 * design/07 §2, §5; kontrak 03 §2.2 D-152/D-153; teks dan pola D-154). Alur ujung-ke-ujung + DB + toast + fokus/keyboard
 * D-114 + K1; isi komponen sudah dibuktikan Vitest.
 */
const NO_SHOW_DIALOG = '[data-test="mark-no-show-dialog"]';
const RESTORE_DIALOG = '[data-test="restore-dialog"]';
const REORDER_PANEL = '[data-test="queue-reorder-panel"]';

/** Klik item menu baris `$label` setelah membuka "Menu {nama}" dengan keyboard. */
function queueMenuItem(mixed $page, Appointment $appointment, string $label): mixed
{
    return $page->keys("@queue-menu-{$appointment->id}", ['Enter'])
        ->assertSeeIn('[role="menu"]', $label)
        ->click('[role="menuitem"]:has-text("'.$label.'")');
}

/** Urutan baris di tabel antrean (data-test). */
function queueRowOrder(mixed $page, string $selector = '[data-test="queue-table"] tbody tr'): array
{
    return $page->script("() => [...document.querySelectorAll('{$selector}')].map((el) => el.dataset.test)");
}

it('QUEUE-05/07, Q44, D-152, D-154 butir 2, D-114: Tandai Tidak Hadir dari rekomendasi (keyboard) — dialog bernama pasien, fokus awal Kembali, Esc kembali ke pemicu, konfirmasi → toast, status, DB, fokus ke menu baris', function () {
    $session = queueSession(queueFixture());
    $lina = queueRow($session, AppointmentStatus::Late, 1, 'Lina Marlina');
    $budi = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);

    $page = queuePage();
    $page->script("() => document.querySelector('[data-test=\"mark-no-show-{$lina->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertAttribute("@mark-no-show-{$lina->id}", 'aria-label', 'Tandai Tidak Hadir Lina Marlina');

    $page->keys("@mark-no-show-{$lina->id}", ['Enter'])
        ->assertPresent(NO_SHOW_DIALOG)
        ->assertSeeIn(NO_SHOW_DIALOG, 'Tandai Lina Marlina tidak hadir?')
        ->assertSeeIn(NO_SHOW_DIALOG, 'Kuota sesi tetap terpakai. Pasien bisa dipulihkan ke antrean nanti.')
        ->assertScript('document.activeElement.dataset.test', 'mark-no-show-back')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        // Escape saat dialog masih beranimasi tidak menutupnya (D-111 b): tunggu animasi selesai.
        ->assertScript("document.querySelector('[data-test=\"mark-no-show-dialog\"]').getAnimations().length === 0", true)
        ->keys(NO_SHOW_DIALOG, ['Escape'])
        ->assertMissing(NO_SHOW_DIALOG)
        ->assertScript('document.activeElement.dataset.test', "mark-no-show-{$lina->id}");

    expect($lina->refresh()->status)->toBe(AppointmentStatus::Late);

    $page->keys("@mark-no-show-{$lina->id}", ['Enter'])
        ->assertSeeIn(NO_SHOW_DIALOG, 'Tandai Lina Marlina tidak hadir?')
        ->assertScript("document.querySelector('[data-test=\"mark-no-show-dialog\"]').dataset.state", 'open')
        ->assertScript("document.querySelector('[data-test=\"mark-no-show-dialog\"]').getAnimations().length === 0", true);
    $page->keys('@mark-no-show-back', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'mark-no-show-confirm')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@mark-no-show-confirm', ['Enter'])
        ->assertSeeIn('[data-sonner-toast]', 'Pasien Lina Marlina (nomor 1) ditandai tidak hadir.')
        ->assertMissing(NO_SHOW_DIALOG)
        ->assertSeeIn("@queue-row-{$lina->id}", 'Tidak Hadir')
        ->assertMissing("@late-recommendation-{$lina->id}")
        ->assertScript('document.activeElement.dataset.test', "queue-menu-{$lina->id}");

    expect($lina->refresh()->status)->toBe(AppointmentStatus::NoShow)
        ->and($budi->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('QUEUE-05, D-152, D-154 butir 1/2, design/04 §9.4: Tandai Tidak Hadir dari menu baris pasien Terdaftar; galat 422 tampil di dalam dialog tanpa toast', function () {
    $session = queueSession(queueFixture());
    $ani = queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');
    $dodi = queueRow($session, AppointmentStatus::Waiting, 4, 'Dodi Pratama', ['checked_in_at' => now()]);

    $page = queuePage();
    queueMenuItem($page, $ani, 'Tandai Tidak Hadir')
        ->assertSeeIn(NO_SHOW_DIALOG, 'Tandai Ani Lestari tidak hadir?')
        ->click('@mark-no-show-confirm')
        ->assertSeeIn('[data-sonner-toast]', 'Pasien Ani Lestari (nomor 3) ditandai tidak hadir.')
        ->assertSeeIn("@queue-row-{$ani->id}", 'Tidak Hadir')
        // Dialog Ani harus benar-benar hilang (tanpa animasi tersisa) sebelum dialog Dodi dibuka: dua dialog yang
        // tumpang-tindih membuat klik konfirmasi mengenai dialog yang sedang menutup.
        ->assertMissing(NO_SHOW_DIALOG)
        ->assertScript('document.getAnimations().length === 0', true);

    expect($ani->refresh()->status)->toBe(AppointmentStatus::NoShow);

    // Petugas lain menyelesaikan Dodi setelah halaman dimuat: Tidak Hadir tidak lagi sah (D-48) → 422 `status`.
    queueMenuItem($page, $dodi, 'Tandai Tidak Hadir')
        ->assertSeeIn(NO_SHOW_DIALOG, 'Tandai Dodi Pratama tidak hadir?')
        ->assertScript("document.querySelector('[data-test=\"mark-no-show-dialog\"]').dataset.state", 'open')
        ->assertScript("document.querySelector('[data-test=\"mark-no-show-dialog\"]').getAnimations().length === 0", true);
    $dodi->update(['status' => AppointmentStatus::Completed]);
    $page->click('@mark-no-show-confirm')
        ->assertPresent('@mark-no-show-error')
        ->assertAttribute('@mark-no-show-error', 'role', 'alert')
        ->assertSeeIn('@mark-no-show-error', 'Tidak Hadir')
        ->assertPresent(NO_SHOW_DIALOG)
        ->assertMissing('[data-sonner-toast]:has-text("Dodi Pratama")');

    expect($dodi->refresh()->status)->toBe(AppointmentStatus::Completed);
});

/*
 * D-166: tick polling yang diproses server di antara POST dan GET redirect-nya dulu memakai flash galat, sehingga Inertia
 * menganggap sukses dan dialog tertutup tanpa alert (flaky di suite paralel). Satu fetch polling dikirim tepat setelah
 * POST agar urutan itu pasti. Kontrak server keempat endpoint: `Feature/Polling/PollingFlashTest` (D-111 butir 5).
 */
it('QUEUE-05, D-154 butir 2, design/04 §9.4 [D-166]: galat 422 Tidak Hadir tetap di dalam dialog walau satu permintaan polling diproses di antara POST dan muat ulang halaman', function () {
    $session = queueSession(queueFixture());
    $dodi = queueRow($session, AppointmentStatus::Waiting, 4, 'Dodi Pratama', ['checked_in_at' => now()]);

    $page = queuePage();
    queueMenuItem($page, $dodi, 'Tandai Tidak Hadir')
        ->assertSeeIn(NO_SHOW_DIALOG, 'Tandai Dodi Pratama tidak hadir?')
        ->assertScript("document.querySelector('[data-test=\"mark-no-show-dialog\"]').dataset.state", 'open')
        ->assertScript("document.querySelector('[data-test=\"mark-no-show-dialog\"]').getAnimations().length === 0", true);
    $page->script("() => { const send = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.send = function (...args) { send.apply(this, args); fetch('/polling/staff/sessions/{$session->id}/queue', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }); }; return true; }");
    $dodi->update(['status' => AppointmentStatus::Completed]);
    $page->click('@mark-no-show-confirm')
        ->assertPresent('@mark-no-show-error')
        ->assertAttribute('@mark-no-show-error', 'role', 'alert')
        ->assertSeeIn('@mark-no-show-error', 'Tidak Hadir')
        ->assertPresent(NO_SHOW_DIALOG)
        ->assertMissing('[data-sonner-toast]:has-text("Dodi Pratama")');

    expect($dodi->refresh()->status)->toBe(AppointmentStatus::Completed);
});

it('QUEUE-08, TC-23, D-152, D-154 butir 3, D-114: Pulihkan ke antrean dari menu (keyboard) — opsi posisi "Paling akhir"/"Setelah nomor N · nama", pilih posisi → toast, urutan, DB', function () {
    $session = queueSession(queueFixture());
    $lina = queueRow($session, AppointmentStatus::NoShow, 1, 'Lina Marlina');
    $budi = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);
    $ani = queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');
    queueRow($session, AppointmentStatus::Completed, 4, 'Eka Putri');

    $page = queuePage();
    queueMenuItem($page, $lina, 'Pulihkan ke antrean')
        ->assertPresent(RESTORE_DIALOG)
        ->assertSeeIn(RESTORE_DIALOG, 'Pulihkan Lina Marlina ke antrean?')
        ->assertSeeIn(RESTORE_DIALOG, 'Status menjadi Menunggu. Nomor antrean tidak berubah.')
        ->assertSeeIn(RESTORE_DIALOG.' label', 'Posisi di antrean')
        ->assertSeeIn('#after_appointment_id', 'Paling akhir')
        ->assertScript('document.activeElement.id', 'after_appointment_id')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys('#after_appointment_id', ['Enter'])->assertPresent('[role="listbox"]');
    expect($page->script('() => [...document.querySelectorAll(\'[role="listbox"] [role="option"]\')].map((o) => o.textContent)'))
        ->toBe(['Paling akhir', 'Setelah nomor 2 · Budi Santoso', 'Setelah nomor 3 · Ani Lestari']);

    $page->keys('[role="option"]:has-text("Setelah nomor 2 · Budi Santoso")', ['Enter'])
        ->assertSeeIn('#after_appointment_id', 'Setelah nomor 2 · Budi Santoso');
    $page->keys('@restore-confirm', ['Enter'])
        ->assertSeeIn('[data-sonner-toast]', 'Pasien Lina Marlina (nomor 1) dikembalikan ke antrean.')
        ->assertMissing(RESTORE_DIALOG)
        ->assertSeeIn("@queue-row-{$lina->id}", 'Menunggu')
        ->assertScript('document.activeElement.dataset.test', "queue-menu-{$lina->id}");

    expect(array_slice(queueRowOrder($page), 0, 3))->toBe(["queue-row-{$budi->id}", "queue-row-{$lina->id}", "queue-row-{$ani->id}"])
        ->and($lina->refresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($lina->sort_order)->toBe(3)
        ->and($ani->refresh()->sort_order)->toBe(4);
});

it('QUEUE-08, D-152, D-154 butir 3, design/04 §2.1: galat 422 after_appointment_id tampil di bawah pemilih posisi, dialog tetap terbuka, tanpa toast, DB tidak berubah', function () {
    $session = queueSession(queueFixture());
    $lina = queueRow($session, AppointmentStatus::NoShow, 1, 'Lina Marlina');
    $ani = queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');

    $page = queuePage();
    queueMenuItem($page, $lina, 'Pulihkan ke antrean')->assertPresent(RESTORE_DIALOG);
    $page->click('#after_appointment_id')
        ->click('[role="option"]:has-text("Setelah nomor 3 · Ani Lestari")')
        ->assertSeeIn('#after_appointment_id', 'Setelah nomor 3 · Ani Lestari');

    // Acuan dibatalkan petugas lain setelah dialog dibuka → bukan acuan sah lagi.
    $ani->update(['status' => AppointmentStatus::Cancelled]);
    $page->click('@restore-confirm')
        ->assertSeeIn('#after_appointment_id-error', 'Pilih pasien lain yang masih ada di antrean sesi ini.')
        ->assertAttribute('#after_appointment_id', 'aria-invalid', 'true')
        ->assertAttribute('#after_appointment_id', 'aria-describedby', 'after_appointment_id-error')
        ->assertScript('document.activeElement.id', 'after_appointment_id')
        ->assertPresent(RESTORE_DIALOG)
        ->assertMissing('[data-sonner-toast]');

    expect($lina->refresh()->status)->toBe(AppointmentStatus::NoShow);
});

it('QUEUE-02, D-153, D-154 butir 4–7, design/04 §7.3, D-114: mode "Atur urutan" dengan keyboard — naik/turun, fokus ikut baris, aksi lain nonaktif beralasan, alasan wajib, simpan → toast + urutan + DB, fokus kembali', function () {
    $session = queueSession(queueFixture());
    $cici = queueRow($session, AppointmentStatus::InService, 1, 'Cici Rahma');
    $budi = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);
    $ani = queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');
    $dodi = queueRow($session, AppointmentStatus::Late, 4, 'Dodi Pratama');

    $page = queuePage()->assertSeeIn('@queue-reorder-start', 'Atur urutan');
    $page->script('() => document.querySelector(\'[data-test="queue-reorder-start"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertScript('document.querySelector(\'[data-test="queue-reorder-start"]\').className.includes("border-input")', true);

    $page->keys('@queue-reorder-start', ['Enter'])
        ->assertPresent(REORDER_PANEL)
        ->assertSeeIn(REORDER_PANEL.' h2', 'Atur urutan')
        ->assertMissing('[data-test="queue-table"]')
        ->assertMissing('@queue-reorder-start')
        ->assertAttribute('@queue-call-next', 'disabled', '')
        ->assertSeeIn('@queue-call-next-reason', 'Simpan atau tinggalkan pengaturan urutan dulu untuk memanggil pasien.')
        ->assertAttribute('@queue-call-next', 'aria-describedby', 'queue-call-next-reason')
        // Masuk mode: fokus ke tombol pindah pertama yang aktif (D-154).
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Turunkan Budi Santoso')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect(queueRowOrder($page, '[data-test^="reorder-row-"]'))
        ->toBe(["reorder-row-{$budi->id}", "reorder-row-{$ani->id}", "reorder-row-{$dodi->id}"])
        // Satu tombol utama aktif: "Simpan urutan" (design/04 §1).
        ->and($page->script('() => [...document.querySelectorAll("main button")].filter((b) => !b.disabled && b.className.includes("bg-primary-gradient ")).map((b) => b.textContent)'))
        ->toBe(['Simpan urutan']);

    $page->keys("@reorder-down-{$budi->id}", ['Enter'])
        ->assertScript('document.activeElement.dataset.test', "reorder-down-{$budi->id}")
        ->assertSeeIn('@reorder-announcement', 'Budi Santoso dipindah ke posisi 2 dari 3.');
    $page->keys("@reorder-down-{$budi->id}", ['Enter'])
        // Ujung bawah: tombol turun nonaktif → fokus ke tombol naik baris yang sama.
        ->assertScript('document.activeElement.dataset.test', "reorder-up-{$budi->id}")
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect(queueRowOrder($page, '[data-test^="reorder-row-"]'))
        ->toBe(["reorder-row-{$ani->id}", "reorder-row-{$dodi->id}", "reorder-row-{$budi->id}"]);

    // Alasan kosong → galat server di bawah field, fokus ke field, mode tetap.
    $page->keys('@reorder-save', ['Enter'])
        ->assertSeeIn('#reason-error', 'Alasan wajib diisi.')
        ->assertScript('document.activeElement.id', 'reason')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertPresent(REORDER_PANEL)
        ->assertMissing('[data-sonner-toast]');

    $page->type('#reason', 'Pasien lansia didahulukan')
        ->keys('#reason', ['Enter'])
        ->assertSeeIn('[data-sonner-toast]', 'Urutan antrean diperbarui.')
        ->assertMissing(REORDER_PANEL)
        ->assertPresent('[data-test="queue-table"]')
        ->assertScript('document.activeElement.dataset.test', 'queue-reorder-start')
        // Keluar mode: alasan nonaktif kembali dari server (D-148), bukan teks mode atur urutan.
        ->assertSeeIn('@queue-call-next-reason', 'Pasien nomor 1 masih diperiksa.');

    expect(queueRowOrder($page))->toBe(["queue-row-{$cici->id}", "queue-row-{$ani->id}", "queue-row-{$dodi->id}", "queue-row-{$budi->id}"]);
    $orders = Appointment::query()->whereKey([$ani->id, $dodi->id, $budi->id])->orderBy('sort_order')->pluck('id')->all();
    expect($orders)->toBe([$ani->id, $dodi->id, $budi->id])
        ->and($budi->refresh()->queue_number)->toBe(2);
});

it('QUEUE-02, D-154 butir 6, design/07 §2: "Kembali" membuang perubahan urutan tanpa mengirim; galat 422 daftar basi tampil di panel tanpa toast', function () {
    $session = queueSession(queueFixture());
    $budi = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);
    $ani = queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');

    $page = queuePage();
    $page->click('@queue-reorder-start')
        ->click("@reorder-down-{$budi->id}")
        ->assertScript("document.querySelector('[data-test^=\"reorder-row-\"]').dataset.test", "reorder-row-{$ani->id}")
        ->assertSeeIn('@reorder-back', 'Kembali')
        ->keys('@reorder-back', ['Enter'])
        ->assertMissing(REORDER_PANEL)
        ->assertScript('document.activeElement.dataset.test', 'queue-reorder-start')
        ->assertMissing('[data-sonner-toast]');

    expect(queueRowOrder($page))->toBe(["queue-row-{$budi->id}", "queue-row-{$ani->id}"])
        ->and($budi->refresh()->sort_order)->toBe(2);

    // Masuk lagi: urutan awal dari server (bukan sisa perubahan lama).
    $page->click('@queue-reorder-start');
    expect(queueRowOrder($page, '[data-test^="reorder-row-"]'))->toBe(["reorder-row-{$budi->id}", "reorder-row-{$ani->id}"]);

    // Petugas lain menandai Ani tidak hadir → daftar basi (D-153) → 422 `ordered_appointment_ids`.
    $ani->update(['status' => AppointmentStatus::NoShow]);
    $page->click("@reorder-down-{$budi->id}")
        ->type('#reason', 'Pasien lansia didahulukan')
        ->click('@reorder-save')
        ->assertPresent('@reorder-error')
        ->assertAttribute('@reorder-error', 'role', 'alert')
        ->assertSeeIn('@reorder-error', 'Urutan tidak dapat disimpan')
        ->assertSeeIn('@reorder-error', 'Urutan antrean tidak valid atau sudah berubah. Muat ulang antrean lalu coba lagi.')
        ->assertPresent(REORDER_PANEL)
        ->assertMissing('[data-sonner-toast]');

    expect($budi->refresh()->sort_order)->toBe(2);
});

it('design/03 §6, design/04 §1/§7.3/§8.1, NFR-01 K1 (D-111), D-154: 390/768/1440 — rekomendasi, dialog Pulihkan, dan mode "Atur urutan" tanpa scroll horizontal; kontrol 44/40px; dialog ≤480px di dalam layar', function () {
    $session = queueSession(queueFixture());
    $long = 'Muhammad Abdurrahman Al-Fatih Prasetyo Wicaksono Nugraha Santoso';
    $late = queueRow($session, AppointmentStatus::Late, 1, $long);
    $noShow = queueRow($session, AppointmentStatus::NoShow, 2, 'Lina Marlina');
    $waiting = queueRow($session, AppointmentStatus::Waiting, 3, 'Budi Santoso', ['checked_in_at' => now()]);

    $measure = <<<'JS'
        () => {
            const height = (selector) => Math.round(document.querySelector(selector).getBoundingClientRect().height);
            const dialog = document.querySelector('[data-test="restore-dialog"]');
            const panel = document.querySelector('[data-test="queue-reorder-panel"]');
            const rect = dialog ? dialog.getBoundingClientRect() : null;

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                dialogInside: rect === null ? null : rect.left >= 0 && rect.right <= window.innerWidth && rect.top >= 0 && rect.bottom <= window.innerHeight,
                dialogWidth: rect === null ? null : Math.round(rect.width),
                dialogControls: dialog ? ['#after_appointment_id', '[data-test="restore-back"]', '[data-test="restore-confirm"]'].map(height) : null,
                panelControls: panel ? [...panel.querySelectorAll('[data-test^="reorder-up-"], [data-test^="reorder-down-"]')].map((b) => [Math.round(b.getBoundingClientRect().width), Math.round(b.getBoundingClientRect().height)]) : null,
                panelFields: panel ? ['#reason', '[data-test="reorder-back"]', '[data-test="reorder-save"]'].map(height) : null,
                clipped: [...document.querySelectorAll('[role="dialog"] h2, [role="dialog"] p, [role="dialog"] button, [data-test="queue-reorder-panel"] p, [data-test="queue-reorder-panel"] button')].filter((el) => el.scrollWidth > el.clientWidth + 1).length,
                startHeight: document.querySelector('[data-test="queue-reorder-start"]') ? height('[data-test="queue-reorder-start"]') : null,
            };
        }
        JS;

    foreach ([[390, 844], [768, 1024], [1440, 900]] as [$width, $height]) {
        $control = $width < 768 ? 44 : 40;
        $page = visit('/staff/queue')->resize($width, $height)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@mark-no-show-{$late->id}", 'Tandai Tidak Hadir');

        $m = $page->script($measure);
        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal (tabel)")
            ->and($m['startHeight'])->toBe($control, "lebar {$width}: tinggi Atur urutan");

        queueMenuItem($page, $noShow, 'Pulihkan ke antrean')->assertPresent(RESTORE_DIALOG)
            ->assertScript("document.querySelector('[data-test=\"restore-dialog\"]').getAnimations().length === 0", true);
        $m = $page->script($measure);
        expect($m['dialogInside'])->toBeTrue("lebar {$width}: dialog di dalam layar")
            ->and($m['dialogWidth'])->toBeLessThanOrEqual(480, "lebar {$width}: dialog ≤480px")
            ->and($m['dialogControls'])->toBe([$control, $control, $control], "lebar {$width}: kontrol dialog")
            ->and($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal (dialog)");
        $page->keys(RESTORE_DIALOG, ['Escape'])->assertMissing(RESTORE_DIALOG);

        $page->click('@queue-reorder-start')->assertPresent(REORDER_PANEL);
        $m = $page->script($measure);
        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal (atur urutan)")
            ->and($m['panelControls'])->toBe(array_fill(0, 4, [$control, $control]), "lebar {$width}: tombol naik/turun")
            ->and($m['panelFields'])->toBe([$control, $control, $control], "lebar {$width}: alasan + tombol")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: tanpa teks terpotong");
        $page->click('@reorder-back')->assertMissing(REORDER_PANEL);
    }

    expect($waiting->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

/** Nilai Select (trigger → elemen nilai): membungkus lebih dari satu baris, tanpa ellipsis, di dalam wadah (D-334, pengecualian disengaja). */
const QUEUE_WRAPPING_SELECT_PROBE = <<<'JS'
(selector) => {
    const trigger = document.querySelector(selector);
    const value = trigger.querySelector('[data-slot="select-value"]');
    const style = getComputedStyle(value);
    const lineHeight = parseFloat(style.lineHeight);
    const rect = trigger.getBoundingClientRect();
    const container = trigger.closest('[role="dialog"]') ?? document.querySelector('main');
    const bounds = container.getBoundingClientRect();

    return {
        lines: Math.round(value.getBoundingClientRect().height / lineHeight),
        textOverflow: style.textOverflow, whiteSpace: style.whiteSpace, overflow: style.overflowX,
        valueFits: value.scrollWidth <= value.clientWidth + 1,
        triggerInside: rect.left >= bounds.left - 0.5 && rect.right <= bounds.right + 0.5 && rect.right <= window.innerWidth + 0.5,
        documentScrolls: document.documentElement.scrollWidth > window.innerWidth,
    };
}
JS;

it('D-334 (pengecualian disengaja, design/03 §6, D-149 butir 4): pemilih Sesi antrean di 390px tetap MEMBUNGKUS teks sesi panjang (lebih dari satu baris, tanpa ellipsis), trigger di dalam wadah, tanpa scroll horizontal', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $staff->doctor->update(['display_name' => 'drg. Demo Fiktif Ani Hastuti Wulandari Setiawan M.Kom. Sp.KG']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama Kota Makassar Sulawesi Selatan Indonesia Timur Raya', 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($staff);
    queueSession($practice, 30);
    queueSession($practice, 20);

    $page = queuePage(width: 390);
    $g = $page->script('('.QUEUE_WRAPPING_SELECT_PROBE.')("#queue-session")');

    expect($g['lines'])->toBeGreaterThan(1, 'teks sesi membungkus ke lebih dari satu baris')
        ->and($g['textOverflow'])->not->toBe('ellipsis')
        ->and($g['whiteSpace'])->toBe('normal')
        ->and($g['overflow'])->not->toBe('hidden', 'nilai tidak dipotong (truncate kit ditimpa)')
        ->and($g['valueFits'])->toBeTrue()
        ->and($g['triggerInside'])->toBeTrue('trigger tidak melewati wadah')
        ->and($g['documentScrolls'])->toBeFalse();
    $page->assertNoConsoleLogs();
});

it('D-334 (pengecualian disengaja, pola pemilih sesi D-149): pemilih "Posisi di antrean" di dialog Pulihkan (390px) membungkus nama panjang, tanpa ellipsis dan tanpa melewati dialog', function () {
    $session = queueSession(queueFixture());
    $lina = queueRow($session, AppointmentStatus::NoShow, 1, 'Lina Marlina');
    queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso Wijayakusuma Pratama Jaya Kusumawardhani Putra Mahkota', ['checked_in_at' => now()]);

    $page = queuePage(width: 390);
    queueMenuItem($page, $lina, 'Pulihkan ke antrean')->assertPresent(RESTORE_DIALOG);
    $page->click('#after_appointment_id')->click('[role="option"]:has-text("Setelah nomor 2")')->assertMissing('[role="listbox"]');
    $g = $page->script('('.QUEUE_WRAPPING_SELECT_PROBE.')("#after_appointment_id")');

    expect($g['lines'])->toBeGreaterThan(1, 'teks posisi membungkus ke lebih dari satu baris')
        ->and($g['textOverflow'])->not->toBe('ellipsis')
        ->and($g['whiteSpace'])->toBe('normal')
        ->and($g['overflow'])->not->toBe('hidden')
        ->and($g['triggerInside'])->toBeTrue('trigger tidak melewati dialog')
        ->and($g['documentScrolls'])->toBeFalse();
    $page->assertNoConsoleLogs();
});
