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
 * detail", keyboard D-114. K1 390/768/1440 ada di `ResponsiveLayoutTest`. Polling (T5.5), "Atur urutan", Tidak Hadir,
 * dan Pulihkan (T5.2/T5.3) bukan bagian halaman ini. Waktu nyata: browser tidak memakai travelTo.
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

function queuePage(string $query = ''): mixed
{
    return visit('/staff/queue'.$query)->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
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
        ->and($page->script('() => [...document.querySelectorAll("main button")].filter((b) => b.className.includes("bg-primary ")).map((b) => b.textContent)'))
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

it('D-148, D-149 butir 3: tanpa sesi hari ini — h1 Antrean, kalimat "Tidak ada sesi hari ini.", kartu angka 0, tanpa angka, tombol utama, dan pemilih', function () {
    queueFixture();

    $page = queuePage()
        ->assertScript("document.querySelector('main h1').textContent", 'Antrean')
        ->assertSeeIn('@queue-no-session', 'Tidak ada sesi hari ini.')
        ->assertSeeIn('@queue-count-registered-value', '0')
        ->assertSeeIn('@queue-count-completed-value', '0')
        ->assertMissing('@now-serving')
        ->assertMissing('@queue-call-next')
        ->assertMissing('@queue-session-picker')
        ->assertMissing('[data-test="queue-table"]');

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

it('QUEUE-12, Q44, design/04 §7.3, D-151: baris Terlambat memuat alert rekomendasi Tidak Hadir di dalam barisnya (di bawah No. RM); baris lain tidak; tombol belum ada (dialog = T5.3-03)', function () {
    $session = queueSession(queueFixture());
    $late = queueRow($session, AppointmentStatus::Late, 1, 'Lina Marlina');
    $waiting = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);

    $page = queuePage();
    $page->assertSeeIn("@late-recommendation-{$late->id}", 'Belum check-in setelah batas toleransi. Tandai tidak hadir?')
        ->assertAttribute("@late-recommendation-{$late->id}", 'role', 'status')
        ->assertMissing("@late-recommendation-{$waiting->id}")
        ->assertMissing("@mark-no-show-{$late->id}")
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
