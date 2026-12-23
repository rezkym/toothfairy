<?php

use App\Actions\Queue\SaveSessionDelay;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/DateFieldHelpers.php';
require_once __DIR__.'/AssistantCalendarHelpers.php';

/**
 * QUEUE-01, QUEUE-03 (sisi petugas), QUEUE-04, QUEUE-10; halaman `staff/queue/show` (domains/05-queue/ui.md §2, design/04-components/02-cards-alerts-badges.md §5 kartu
 * angka, §8.1, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, domains/05-queue/ui.md §3, design/04-components/05-overlays-feedback.md §7, §8; design/03-layout-navigation-sidebar.md §2.1, design/03-layout-navigation.md §5, §6; design/05-ux-writing.md §4, §8, §15, design/06-accessibility.md §Fokus keyboard; teks dan pola D-149). Props, izin, dan
 * aksi server sudah dibuktikan `Feature/Queue/QueuePageTest` dan `QueueActionHttpTest` (D-148); komponen oleh Vitest
 * (`queue-table.test.tsx`, `now-serving-number.test.tsx`, `app-sidebar.test.tsx`); isi halaman (judul, header, kartu angka,
 * alasan Panggil berikutnya, keadaan tanpa sesi) oleh Vitest halaman `pages/staff/queue/show.test.tsx` [D-402]. Di sini hanya
 * yang butuh browser: alur aksi + toast + fokus, alert galat 422, pemilih sesi, menu "Lihat detail", keyboard D-114. K1 390/768/1440 ada di `ResponsiveLayoutTest`. Polling (T5.5) belum ada. Dialog Tidak Hadir,
 * Pulihkan, dan mode "Atur urutan" (MT-T5.3-03, D-152/D-153/D-154) diuji di bagian akhir file ini, termasuk K1-nya; isi
 * komponennya oleh Vitest (`mark-no-show-dialog`, `restore-to-queue-dialog`, `queue-reorder-panel`, `queue-table`).
 * Waktu nyata: browser tidak memakai travelTo.
 */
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

/** Jam `HH.mm` di zona cabang (design/05-ux-writing.md §15.1). */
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

it('QUEUE-04, design/04-components/02-cards-alerts-badges.md §3, design/04-components/05-overlays-feedback.md §7, D-149 butir 9: galat 422 tampil sebagai alert danger di atas tabel tanpa toast, hilang saat aksi berikutnya', function () {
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

it('D-148, D-149 butir 4, design/04-components/05-overlays-feedback.md §8: pemilih sesi (> 1 sesi) mengganti sesi lewat URL; sesi tanpa pendaftar menampilkan kalimat kosong dengan bingkai tetap', function () {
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
        // D-718: sesi kosong memberi satu keterangan untuk kedua tombol (Panggil berikutnya dan Jadwal mundur).
        ->assertMissing('@queue-call-next-reason')
        ->assertSeeIn('@queue-delay-blocked-reason', 'Belum ada pasien di sesi ini.');

    $page->click('#queue-session')
        ->assertSeeIn('[role="listbox"]', $option($first))
        ->click('[role="option"]:has-text("'.queueRange($second).'")')
        ->assertQueryStringHas('session_id', (string) $second->id)
        ->assertSeeIn('#queue-session', $option($second))
        ->assertSeeIn('[data-test="queue-table"]', 'Ani Lestari')
        ->assertMissing('@queue-empty')
        ->assertSeeIn('@queue-count-registered-value', '1');
});

it('D-28, D-149 butir 8, design/04-components/03-tables-lists.md §Aksi baris: menu baris "Menu {nama}" berisi "Lihat detail" ke staff/appointments/show, bisa dengan keyboard', function () {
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

it('design/03-layout-navigation.md §6, design/04-components/04-data-table.md §Pemakaian dan fitur [D-265]: kolom pilih baris tidak membuat tabel antrean melebihi wadahnya di 768/1024/1440 (aksi dan menu tidak terpotong)', function () {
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
 * MT-T5.3-03 — dialog Tidak Hadir, Pulihkan, dan mode "Atur urutan" (QUEUE-02/05/08; domains/05-queue/ui.md §3, design/04-components/05-overlays-feedback.md §1, §7;
 * design/05-ux-writing.md §4, design/06-accessibility.md §Fokus keyboard; kontrak domains/05-queue/backend.md §3 D-152/D-153; teks dan pola D-154). Alur ujung-ke-ujung + DB + toast + fokus/keyboard
 * D-114 + K1; isi komponen sudah dibuktikan Vitest.
 */
const NO_SHOW_DIALOG = '[data-test="mark-no-show-dialog"]';
// Dialog Tidak Hadir selesai membuka: tepat satu dialog, `data-state` open, dan tidak ada animasi yang masih berjalan di dialog
// (beserta anak-anaknya) maupun overlay-nya. Tidak memakai `document.getAnimations()` global: toast, spinner, atau
// `animate-pulse` yang tidak berkaitan tidak boleh menahan penantian. Pola sama dengan ONBOARDING_SHEET_SETTLED.
const NO_SHOW_DIALOG_SETTLED = '() => { const dialogs = document.querySelectorAll(\'[data-test="mark-no-show-dialog"]\'); if (dialogs.length !== 1) { return false; } const dialog = dialogs[0]; const overlay = document.querySelector(\'[data-slot="dialog-overlay"]\'); const animations = [...dialog.getAnimations({ subtree: true }), ...(overlay === null ? [] : overlay.getAnimations({ subtree: true }))]; return dialog.dataset.state === "open" && animations.every((animation) => animation.playState !== "running"); }';
// Dialog menutup tuntas: tidak ada satu pun `[role="dialog"]` tersisa (dialog yang sedang menutup masih ada di DOM).
const NO_SHOW_DIALOG_CLOSED = '() => document.querySelectorAll(\'[role="dialog"]\').length === 0';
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

it('QUEUE-05/07, domains/05-queue/spec.md §3 QUEUE-12 (dulu Q44), D-152, D-154 butir 2, D-114: Tandai Tidak Hadir dari rekomendasi (keyboard) — dialog bernama pasien, fokus awal Kembali, Esc kembali ke pemicu, konfirmasi → toast, status, DB, fokus ke menu baris', function () {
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
        ->assertSeeIn(NO_SHOW_DIALOG, 'Tempat pasien di kuota sesi langsung dibuka kembali. Pasien bisa dipulihkan ke antrean nanti.')
        ->assertScript('document.activeElement.dataset.test', 'mark-no-show-back')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        // Escape saat dialog masih beranimasi tidak menutupnya (D-111 b): tunggu animasi selesai.
        ->assertScript(NO_SHOW_DIALOG_SETTLED, true)
        ->keys(NO_SHOW_DIALOG, ['Escape'])
        ->assertMissing(NO_SHOW_DIALOG)
        ->assertScript('document.activeElement.dataset.test', "mark-no-show-{$lina->id}");

    expect($lina->refresh()->status)->toBe(AppointmentStatus::Late);

    $page->keys("@mark-no-show-{$lina->id}", ['Enter'])
        ->assertSeeIn(NO_SHOW_DIALOG, 'Tandai Lina Marlina tidak hadir?')
        ->assertScript(NO_SHOW_DIALOG_SETTLED, true);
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

it('QUEUE-05, D-152, D-154 butir 1/2, design/04-components/05-overlays-feedback.md §7: Tandai Tidak Hadir dari menu baris pasien Terdaftar; galat 422 tampil di dalam dialog tanpa toast', function () {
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
        ->assertScript(NO_SHOW_DIALOG_CLOSED, true);

    expect($ani->refresh()->status)->toBe(AppointmentStatus::NoShow);

    // Petugas lain menyelesaikan Dodi setelah halaman dimuat: Tidak Hadir tidak lagi sah (D-48) → 422 `status`.
    queueMenuItem($page, $dodi, 'Tandai Tidak Hadir')
        ->assertSeeIn(NO_SHOW_DIALOG, 'Tandai Dodi Pratama tidak hadir?')
        ->assertScript(NO_SHOW_DIALOG_SETTLED, true);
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
it('QUEUE-05, D-154 butir 2, design/04-components/05-overlays-feedback.md §7 [D-166]: galat 422 Tidak Hadir tetap di dalam dialog walau satu permintaan polling diproses di antara POST dan muat ulang halaman', function () {
    $session = queueSession(queueFixture());
    $dodi = queueRow($session, AppointmentStatus::Waiting, 4, 'Dodi Pratama', ['checked_in_at' => now()]);

    $page = queuePage();
    queueMenuItem($page, $dodi, 'Tandai Tidak Hadir')
        ->assertSeeIn(NO_SHOW_DIALOG, 'Tandai Dodi Pratama tidak hadir?')
        ->assertScript(NO_SHOW_DIALOG_SETTLED, true);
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

it('QUEUE-08, D-152, D-154 butir 3, design/04-components/01-buttons-forms.md §5: galat 422 after_appointment_id tampil di bawah pemilih posisi, dialog tetap terbuka, tanpa toast, DB tidak berubah', function () {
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

const FULL_FOCUS_BACK = '[data-test="restore-full-back"]';
const FULL_MESSAGE = 'Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan Lina Marlina ke antrean.';

it('D-640, D-639, domains/05-queue/ui.md §3, design/04-components/05-overlays-feedback.md §1, D-114: Pulihkan saat sesi penuh — konfirmasi "Sesi sudah penuh" (pesan server sekali, fokus awal Kembali, Esc tanpa perubahan), "Tetap pulihkan" mempertahankan posisi pilihan dan melewati kuota', function () {
    $session = queueSession(queueFixture());
    $session->update(['capacity' => 2]);
    $lina = queueRow($session, AppointmentStatus::NoShow, 1, 'Lina Marlina');
    $budi = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);
    $ani = queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');

    $page = queuePage();
    queueMenuItem($page, $lina, 'Pulihkan ke antrean')->assertPresent(RESTORE_DIALOG);
    $page->click('#after_appointment_id')->click('[role="option"]:has-text("Setelah nomor 2 · Budi Santoso")')
        ->keys('@restore-confirm', ['Enter'])
        ->assertSeeIn(RESTORE_DIALOG, 'Sesi sudah penuh')
        ->assertSeeIn(RESTORE_DIALOG, FULL_MESSAGE)
        ->assertScript('document.activeElement.dataset.test', 'restore-full-back')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertMissing('@restore-error')
        ->assertMissing('[data-sonner-toast]')
        ->assertScript('() => document.querySelectorAll(\'[role="dialog"] [role="alert"]\').length', 0)
        ->assertScript('() => document.querySelector(\'[data-test="restore-dialog"]\').textContent.split('.json_encode(FULL_MESSAGE).').length - 1', 1);
    expect($lina->refresh()->status)->toBe(AppointmentStatus::NoShow);

    // Esc menutup tanpa perubahan (D-640); posisi pilihan hilang bersama dialog, dibuka lagi mulai dari "Paling akhir".
    $page->keys(RESTORE_DIALOG, ['Escape'])->assertMissing(RESTORE_DIALOG);
    expect($lina->refresh()->status)->toBe(AppointmentStatus::NoShow)->and($lina->sort_order)->toBe(1);

    queueMenuItem($page, $lina, 'Pulihkan ke antrean')->assertPresent(RESTORE_DIALOG);
    $page->click('#after_appointment_id')->click('[role="option"]:has-text("Setelah nomor 2 · Budi Santoso")')
        ->click('@restore-confirm')->assertPresent(FULL_FOCUS_BACK);
    $page->keys('@restore-full-confirm', ['Enter'])
        ->assertSeeIn('[data-sonner-toast]', 'Pasien Lina Marlina (nomor 1) dikembalikan ke antrean.')
        ->assertMissing(RESTORE_DIALOG)
        ->assertSeeIn("@queue-row-{$lina->id}", 'Menunggu');

    expect($lina->refresh()->status)->toBe(AppointmentStatus::Waiting)->and($lina->sort_order)->toBe(3)
        ->and($ani->refresh()->sort_order)->toBe(4)->and($budi->refresh()->sort_order)->toBe(2);
});

it('D-640, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, NFR-01 K1 (D-111): 390/768/1440 — dialog "Sesi sudah penuh" di dalam layar tanpa scroll horizontal, tombol 44/40px, pesan tidak terpotong', function () {
    $session = queueSession(queueFixture());
    $session->update(['capacity' => 2]);
    $noShow = queueRow($session, AppointmentStatus::NoShow, 1, 'Lina Marlina');
    queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);
    queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');

    $measure = <<<'JS'
        () => {
            const height = (selector) => Math.round(document.querySelector(selector).getBoundingClientRect().height);
            const dialog = document.querySelector('[data-test="restore-dialog"]');
            const rect = dialog.getBoundingClientRect();

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                inside: rect.left >= 0 && rect.right <= window.innerWidth && rect.top >= 0 && rect.bottom <= window.innerHeight,
                width: Math.round(rect.width),
                buttons: ['[data-test="restore-full-back"]', '[data-test="restore-full-confirm"]'].map(height),
                clipped: [...dialog.querySelectorAll('h2, p, button')].filter((el) => el.scrollWidth > el.clientWidth + 1).length,
                animations: dialog.getAnimations().length,
            };
        }
        JS;

    $page = null;
    foreach ([[390, 844], [768, 1024], [1440, 900]] as [$width, $height]) {
        $control = $width < 768 ? 44 : 40;
        $page = ($page ?? visit('/staff/queue'))->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
        queueMenuItem($page, $noShow, 'Pulihkan ke antrean')->assertPresent(RESTORE_DIALOG)->click('@restore-confirm')
            ->assertSeeIn(RESTORE_DIALOG, 'Sesi sudah penuh')->assertPresent(FULL_FOCUS_BACK)
            ->assertScript("document.querySelector('[data-test=\"restore-dialog\"]').getAnimations().length === 0", true);

        $m = $page->script($measure);
        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['inside'])->toBeTrue("lebar {$width}: dialog di dalam layar")
            ->and($m['width'])->toBeLessThanOrEqual(480, "lebar {$width}: dialog ≤480px")
            ->and($m['buttons'])->toBe([$control, $control], "lebar {$width}: tombol dialog")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: tanpa teks terpotong");
        $page->keys(RESTORE_DIALOG, ['Escape'])->assertMissing(RESTORE_DIALOG);
    }

    expect($noShow->refresh()->status)->toBe(AppointmentStatus::NoShow);
});

it('QUEUE-02, D-153, D-154 butir 4–7, domains/05-queue/ui.md §3, D-114: mode "Atur urutan" dengan keyboard — naik/turun, fokus ikut baris, aksi lain nonaktif beralasan, alasan wajib, simpan → toast + urutan + DB, fokus kembali', function () {
    $session = queueSession(queueFixture());
    $cici = queueRow($session, AppointmentStatus::InService, 1, 'Cici Rahma');
    $budi = queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);
    $ani = queueRow($session, AppointmentStatus::Registered, 3, 'Ani Lestari');
    $dodi = queueRow($session, AppointmentStatus::Late, 4, 'Dodi Pratama');

    $page = queuePage()->assertSeeIn('@queue-reorder-start', 'Atur urutan');
    $page->script('() => document.querySelector(\'[data-test="queue-reorder-start"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->assertScript('document.querySelector(\'[data-test="queue-reorder-start"]\').dataset.variant === "outline"', true);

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
        // Satu tombol utama aktif: "Simpan urutan" (design/04-components/01-buttons-forms.md §1).
        ->and($page->script('() => [...document.querySelectorAll("main button")].filter((b) => !b.disabled && b.dataset.variant === "default").map((b) => b.textContent)'))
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

it('QUEUE-02, D-154 butir 6, design/05-ux-writing.md §4: "Kembali" membuang perubahan urutan tanpa mengirim; galat 422 daftar basi tampil di panel tanpa toast', function () {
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

it('design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, domains/05-queue/ui.md §3, design/04-components/05-overlays-feedback.md §1, NFR-01 K1 (D-111), D-151, D-154: 390/768/1440 — rekomendasi (teks dan tanpa scroll horizontal), dialog Pulihkan, dan mode "Atur urutan" tanpa scroll horizontal; kontrol 44/40px; dialog ≤480px di dalam layar', function () {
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
                visibleHeadings: [...document.querySelectorAll('h1')].filter((h) => h.offsetParent !== null).length,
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

    $page = null;
    foreach ([[390, 844], [768, 1024], [1440, 900]] as [$width, $height]) {
        $control = $width < 768 ? 44 : 40;
        $page = ($page ?? visit('/staff/queue'))->resize($width, $height)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@late-recommendation-{$late->id}", 'Tandai tidak hadir?')
            ->assertSeeIn("@mark-no-show-{$late->id}", 'Tandai Tidak Hadir');

        $m = $page->script($measure);
        // D-46: tepat satu h1 terlihat di tiap lebar (top bar <1024px, halaman ≥1024px); isi h1 dibuktikan Vitest `pages/staff/queue/show.test.tsx` [D-402].
        expect($m['visibleHeadings'])->toBe(1, "lebar {$width}: tepat satu h1 terlihat")
            ->and($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal (tabel)")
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

it('D-334 (pengecualian disengaja, design/03-layout-navigation.md §6, D-149 butir 4): pemilih Sesi antrean di 390px tetap MEMBUNGKUS teks sesi panjang (lebih dari satu baris, tanpa ellipsis), trigger di dalam wadah, tanpa scroll horizontal', function () {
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

// Jadwal mundur di halaman antrean (PK-30, D-715; domains/05-queue/ui.md §2 sampai §6, domains/05-queue/spec.md §Jadwal mundur di antrean, design/06-accessibility.md
// §Fokus keyboard, design/03-layout-navigation.md §5 dan §6). Isi komponen dan teksnya sudah dibuktikan Vitest (`queue-delay-bar`, `session-delay-dialog`,
// `remove-session-delay-dialog`, `pages/staff/queue/show`); di sini hanya yang butuh browser: urutan Tab dan fokus, tata letak 390/768/1440, dan ukuran sentuh.
const DELAY_DIALOG = '[data-test="session-delay-dialog"]';
const REMOVE_DELAY_DIALOG = '[data-test="remove-session-delay-dialog"]';
const SESSION_DELAY_WHATSAPP_DIALOG = '[data-test="session-delay-whatsapp-dialog"]';
// Pola `NO_SHOW_DIALOG_SETTLED`: tepat satu dialog, `data-state` open, dan tidak ada animasi yang masih berjalan di dialog atau overlay-nya.
const DELAY_DIALOG_SETTLED = '() => { const dialogs = document.querySelectorAll(\'[data-test="session-delay-dialog"]\'); if (dialogs.length !== 1) { return false; } const dialog = dialogs[0]; const overlay = document.querySelector(\'[data-slot="dialog-overlay"]\'); const animations = [...dialog.getAnimations({ subtree: true }), ...(overlay === null ? [] : overlay.getAnimations({ subtree: true }))]; return dialog.dataset.state === "open" && animations.every((animation) => animation.playState !== "running"); }';
// Pola `DELAY_DIALOG_SETTLED` untuk pop-up "Kirim pemberitahuan" (domains/09-notifications/ui.md §3.3).
const SESSION_DELAY_WHATSAPP_DIALOG_SETTLED = '() => { const dialogs = document.querySelectorAll(\'[data-test="session-delay-whatsapp-dialog"]\'); if (dialogs.length !== 1) { return false; } const dialog = dialogs[0]; const overlay = document.querySelector(\'[data-slot="dialog-overlay"]\'); const animations = [...dialog.getAnimations({ subtree: true }), ...(overlay === null ? [] : overlay.getAnimations({ subtree: true }))]; return dialog.dataset.state === "open" && animations.every((animation) => animation.playState !== "running"); }';
const REMOVE_DELAY_DIALOG_SETTLED = '() => { const dialogs = document.querySelectorAll(\'[data-test="remove-session-delay-dialog"]\'); if (dialogs.length !== 1) { return false; } const dialog = dialogs[0]; const overlay = document.querySelector(\'[data-slot="dialog-overlay"]\'); const animations = [...dialog.getAnimations({ subtree: true }), ...(overlay === null ? [] : overlay.getAnimations({ subtree: true }))]; return dialog.dataset.state === "open" && animations.every((animation) => animation.playState !== "running"); }';
const DELAY_NOTE_255 = 'Dokter masih menunggu hasil rontgen pasien sebelumnya sehingga pemeriksaan berikutnya tertahan. Catatan ini sengaja ditulis panjang supaya terlihat apakah baris tanda membungkusnya dengan rapi di layar ponsel, tablet, dan layar lebar. Selesai. Mohon maaf.';

/** Pasang tanda langsung di database seperti petugas lain (domains/05-queue/backend.md §5); versi antrean naik supaya polling membawanya. */
function queueMarkDelay(AppointmentSession $session, string $setBy = 'Rina Pemasang', int $minutes = 40, SessionDelayReason $reason = SessionDelayReason::DoctorLate, ?string $note = null): void
{
    $session->forceFill([
        'delay_minutes' => $minutes, 'delay_reason' => $reason, 'delay_note' => $note,
        'delay_set_by_user_id' => User::factory()->create(['name' => $setBy])->id, 'delay_set_at' => now(),
    ])->save();
    $session->increment('queue_version');
}

function queueClearDelay(AppointmentSession $session): void
{
    $session->forceFill(array_fill_keys(AppointmentSession::DELAY_COLUMNS, null))->save();
    $session->increment('queue_version');
}

it('D-715, domains/05-queue/ui.md §2 dan §4, design/06-accessibility.md §Fokus keyboard, D-114: pasang, ubah, dan hapus jadwal mundur dengan keyboard saja — fokus awal dan akhir, toast, baris tanda, DB', function () {
    $practice = queueFixture();
    $session = queueSession($practice);
    queueRow($session, AppointmentStatus::Registered, 1, 'Ani Lestari');
    queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);
    $focused = 'document.activeElement.dataset.test';

    $page = queuePage();
    tabUntilFocused($page, 'queue-delay-open')->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    // Pasang: Enter membuka dialog, fokus awal di isian menit, Tab ke Alasan, Enter membuka daftar, Enter memilih "Dokter terlambat datang".
    $page->keys('html > body', ['Enter'])
        ->assertScript(DELAY_DIALOG_SETTLED, true)
        ->assertSeeIn(DELAY_DIALOG, 'Pasang jadwal mundur')
        ->assertScript('document.activeElement.id', 'minutes')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['4', '0', 'Tab'])
        ->assertScript('document.activeElement.id', 'reason')
        ->keys('html > body', ['Enter'])
        ->assertPresent('[role="listbox"]')
        ->assertScript('document.activeElement.textContent', 'Dokter terlambat datang')
        ->keys('[role="option"]:has-text("Dokter terlambat datang")', ['Enter'])
        ->assertMissing('[role="listbox"]')
        ->assertSeeIn('#reason', 'Dokter terlambat datang')
        ->assertScript('document.activeElement.id', 'reason');
    tabUntilFocused($page, 'session-delay-save');
    // D-938: dua pasien belum dilayani, jadi pop-up "Kirim pemberitahuan" terbuka sesudah Simpan; Esc berarti tidak mengirim, lalu fokus ke "Ubah".
    $page->keys('html > body', ['Enter'])
        ->assertSee('Jadwal mundur disimpan.')
        ->assertMissing(DELAY_DIALOG)
        ->assertScript(SESSION_DELAY_WHATSAPP_DIALOG_SETTLED, true)
        ->keys('html > body', ['Escape'])
        ->assertMissing(SESSION_DELAY_WHATSAPP_DIALOG)
        ->assertSeeIn('@queue-delay-badge', 'Jadwal mundur sekitar 40 menit')
        ->assertSeeIn('@queue-delay-reason', 'Dokter terlambat datang')
        ->assertSeeIn('@queue-delay-set-by', 'Dipasang '.$practice->doctor->user->name.', '.queueClock($session->refresh()->delay_set_at->toImmutable()).' WIB')
        ->assertMissing('@queue-delay-open')
        ->assertScript($focused, 'queue-delay-edit')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect($session->refresh()->delay_minutes)->toBe(40)
        ->and($session->delay_reason)->toBe(SessionDelayReason::DoctorLate)
        ->and($session->delay_note)->toBeNull();

    // Ubah: isian awal dari tanda yang aktif; ganti menjadi 55 menit.
    $page->keys('html > body', ['Enter'])
        ->assertScript(DELAY_DIALOG_SETTLED, true)
        ->assertSeeIn(DELAY_DIALOG, 'Ubah jadwal mundur')
        ->assertScript('document.activeElement.id', 'minutes')
        ->assertScript('document.activeElement.value', '40')
        ->keys('html > body', ['End', 'Backspace', 'Backspace', '5', '5']);
    tabUntilFocused($page, 'session-delay-save');
    $page->keys('html > body', ['Enter'])
        ->assertMissing(DELAY_DIALOG)
        ->assertScript(SESSION_DELAY_WHATSAPP_DIALOG_SETTLED, true)
        ->keys('html > body', ['Escape'])
        ->assertMissing(SESSION_DELAY_WHATSAPP_DIALOG)
        ->assertSeeIn('@queue-delay-badge', 'Jadwal mundur sekitar 55 menit')
        ->assertScript($focused, 'queue-delay-edit');

    expect($session->refresh()->delay_minutes)->toBe(55);

    // Hapus: Tab dari "Ubah" ke "Hapus"; dialog konfirmasi dengan fokus awal "Kembali".
    tabUntilFocused($page, 'queue-delay-remove');
    $page->keys('html > body', ['Enter'])
        ->assertScript(REMOVE_DELAY_DIALOG_SETTLED, true)
        ->assertSeeIn(REMOVE_DELAY_DIALOG, 'Hapus jadwal mundur?')
        ->assertScript($focused, 'remove-session-delay-back')
        ->keys('html > body', ['Tab'])
        ->assertScript($focused, 'remove-session-delay-confirm')
        ->keys('html > body', ['Enter'])
        ->assertSee('Jadwal mundur dihapus.')
        ->assertMissing(REMOVE_DELAY_DIALOG)
        ->assertMissing('@queue-delay-bar')
        ->assertScript($focused, 'queue-delay-open')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect($session->refresh()->delay_minutes)->toBeNull()
        ->and($session->delay_reason)->toBeNull()
        ->and($session->delay_set_by_user_id)->toBeNull();
});

it('D-715, design/03-layout-navigation.md §5 butir 4 dan §6, design/06-accessibility.md §Target sentuh, NFR-01 K1 (D-111): 390/768/1440 — dua tombol header satu baris mulai 768px (bertumpuk di ponsel), baris tanda dengan catatan 255 karakter dan dialog tanpa scroll mendatar, target sentuh sesuai lebar', function () {
    $practice = queueFixture();
    $session = queueSession($practice);
    queueRow($session, AppointmentStatus::Registered, 1, 'Ani Lestari');
    queueRow($session, AppointmentStatus::Waiting, 2, 'Budi Santoso', ['checked_in_at' => now()]);

    $measure = <<<'JS'
        () => {
            const rect = (selector) => document.querySelector(selector)?.getBoundingClientRect() ?? null;
            const clipped = (selector) => [...document.querySelectorAll(selector + ' h2, ' + selector + ' p, ' + selector + ' button, ' + selector + ' label')].filter((el) => el.scrollWidth > el.clientWidth + 1).length;

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                open: rect('[data-test="queue-delay-open"]'),
                callNext: rect('[data-test="queue-call-next"]'),
                bar: rect('[data-test="queue-delay-bar"]'),
                edit: rect('[data-test="queue-delay-edit"]'),
                remove: rect('[data-test="queue-delay-remove"]'),
                barOverflow: (() => { const bar = document.querySelector('[data-test="queue-delay-bar"]'); return bar === null ? false : bar.scrollWidth > bar.clientWidth + 1; })(),
                barClipped: clipped('[data-test="queue-delay-bar"]'),
                card: rect('[data-test="queue-header"]'),
            };
        }
        JS;
    $dialog = <<<'JS'
        () => {
            const dialog = document.querySelector('[data-test="session-delay-dialog"]');
            const rect = dialog.getBoundingClientRect();
            const height = (selector) => Math.round(document.querySelector(selector).getBoundingClientRect().height);

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                inside: rect.left >= 0 && rect.right <= window.innerWidth && rect.top >= 0 && rect.bottom <= window.innerHeight,
                width: Math.round(rect.width),
                scrolls: dialog.scrollWidth > dialog.clientWidth + 1,
                buttons: ['[data-test="session-delay-back"]', '[data-test="session-delay-save"]'].map(height),
                clipped: [...dialog.querySelectorAll('h2, label, button')].filter((el) => el.scrollWidth > el.clientWidth + 1).length,
                noteInside: (() => { const note = document.getElementById('note').getBoundingClientRect(); return note.right <= rect.right && note.left >= rect.left; })(),
            };
        }
        JS;

    $page = null;
    foreach ([[390, 844], [768, 1024], [1440, 900]] as [$width, $height]) {
        $touch = $width < 768 ? 44 : 40;
        $small = $width < 768 ? 44 : 32;

        // Tanpa tanda: satu baris mulai 768px ("Jadwal mundur" di kiri), bertumpuk selebar wadah di ponsel ("Panggil berikutnya" di atas), tanpa teks terpotong.
        queueClearDelay($session);
        $page = ($page ?? visit('/staff/queue'))->resize($width, $height)->refresh()->assertNoJavaScriptErrors()->assertPresent('@queue-delay-open');
        $m = $page->script($measure);
        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and(round($m['open']['height']))->toBe((float) $touch, "lebar {$width}: tinggi Jadwal mundur")
            ->and(round($m['callNext']['height']))->toBe((float) $touch, "lebar {$width}: tinggi Panggil berikutnya")
            ->and($m['callNext']['right'])->toBeLessThanOrEqual($m['card']['right'] + 1, "lebar {$width}: di dalam kartu header");
        expect($page->script('() => [...document.querySelectorAll(\'[data-test="queue-delay-open"], [data-test="queue-call-next"]\')].filter((el) => el.scrollWidth > el.clientWidth + 1).length'))
            ->toBe(0, "lebar {$width}: teks tombol tidak terpotong");
        if ($width < 768) {
            expect($m['callNext']['bottom'])->toBeLessThanOrEqual($m['open']['top'] + 1, "lebar {$width}: Panggil berikutnya di atas Jadwal mundur")
                ->and(abs($m['callNext']['width'] - $m['open']['width']))->toBeLessThanOrEqual(1, "lebar {$width}: kedua tombol sama lebar");
        } else {
            expect(abs($m['open']['top'] - $m['callNext']['top']))->toBeLessThanOrEqual(1, "lebar {$width}: dua tombol satu baris")
                ->and($m['open']['right'])->toBeLessThanOrEqual($m['callNext']['left'] + 1, "lebar {$width}: Jadwal mundur di kiri");
        }

        // Dengan tanda dan catatan "Lainnya" 255 karakter: baris tanda membungkus, tombol Ubah dan Hapus sesuai ukuran sentuh.
        expect(mb_strlen(DELAY_NOTE_255))->toBe(255);
        queueMarkDelay($session, note: DELAY_NOTE_255, reason: SessionDelayReason::Other);
        $page->refresh()->assertNoJavaScriptErrors()->assertSeeIn('@queue-delay-reason', 'Lainnya: Dokter masih menunggu');
        $m = $page->script($measure);
        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal dengan tanda")
            ->and($m['barOverflow'])->toBeFalse("lebar {$width}: baris tanda tanpa gulir samping")
            ->and($m['barClipped'])->toBe(0, "lebar {$width}: teks baris tanda tidak terpotong")
            ->and($m['bar']['right'])->toBeLessThanOrEqual($m['card']['right'] + 1, "lebar {$width}: baris tanda selebar kolom")
            ->and(round($m['edit']['height']))->toBe((float) $small, "lebar {$width}: tinggi Ubah")
            ->and(round($m['remove']['height']))->toBe((float) $small, "lebar {$width}: tinggi Hapus");
        if ($width < 768) {
            expect(abs($m['edit']['width'] - $m['remove']['width']))->toBeLessThanOrEqual(1, "lebar {$width}: Ubah dan Hapus sama lebar")
                ->and($m['edit']['top'])->toBeGreaterThan($m['bar']['top'] + 40, "lebar {$width}: tombol sebaris di bawah teks");
        } else {
            expect($m['edit']['left'])->toBeGreaterThan($m['bar']['left'] + $m['bar']['width'] / 2, "lebar {$width}: tombol di kanan");
        }

        // Dialog Ubah dengan alasan Lainnya dan catatan 255 karakter.
        $page->click('@queue-delay-edit')->assertScript(DELAY_DIALOG_SETTLED, true)
            ->assertScript('document.getElementById("note").value.length', 255);
        $d = $page->script($dialog);
        expect($d['overflow'])->toBeFalse("lebar {$width}: dialog tanpa scroll horizontal halaman")
            ->and($d['inside'])->toBeTrue("lebar {$width}: dialog di dalam layar")
            ->and($d['width'])->toBeLessThanOrEqual(480, "lebar {$width}: dialog ≤480px")
            ->and($d['scrolls'])->toBeFalse("lebar {$width}: dialog tanpa gulir samping")
            ->and($d['buttons'])->toBe([$touch, $touch], "lebar {$width}: tombol dialog")
            ->and($d['clipped'])->toBe(0, "lebar {$width}: tanpa teks terpotong")
            ->and($d['noteInside'])->toBeTrue("lebar {$width}: catatan di dalam dialog");
        $page->keys(DELAY_DIALOG, ['Escape'])->assertMissing(DELAY_DIALOG);
    }
});

it('D-718, domains/05-queue/ui.md §2, design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis, NFR-01 K1 (D-111): sesi kosong menampilkan satu kalimat sebagai keterangan kedua tombol; sesi berpasien tanpa yang menunggu dan sesi hanya Selesai tetap seperti semula (390/768/1440)', function () {
    $practice = queueFixture();
    $session = queueSession($practice);
    $emptySentence = 'Belum ada pasien di sesi ini.';
    $waitingSentence = 'Belum ada pasien yang menunggu di sesi ini.';
    $describedBy = <<<'JS'
        () => ['queue-delay-open', 'queue-call-next'].map((test) => {
            const button = document.querySelector('[data-test="' + test + '"]');
            const id = button.getAttribute('aria-describedby');

            return { id, text: id === null ? null : (document.getElementById(id)?.textContent ?? null), disabled: button.disabled };
        })
        JS;
    $slot = <<<'JS'
        () => {
            const reasons = ['queue-call-next-reason', 'queue-delay-blocked-reason'].map((id) => document.querySelector('[data-test="' + id + '"]')).filter((el) => el !== null);
            const lines = reasons.reduce((sum, el) => sum + Math.round(el.getBoundingClientRect().height / parseFloat(getComputedStyle(el).lineHeight)), 0);
            const container = reasons[0].closest('div');

            return { lines, fits: container.scrollHeight <= container.clientHeight + 1 };
        }
        JS;

    // Tiga sesi dokter yang sama hari ini; halaman memilih sesi lewat `session_id`.
    $withWaiting = queueSession($practice, 20);
    queueRow($withWaiting, AppointmentStatus::Registered, 1, 'Ani Lestari');
    $onlyCompleted = queueSession($practice, 10);
    queueRow($onlyCompleted, AppointmentStatus::Completed, 2, 'Eka Putri');

    foreach ([390, 768, 1440] as $width) {
        // Sesi kosong: satu kalimat untuk kedua tombol.
        $page = queuePage("?session_id={$session->id}", $width)->assertSeeIn('@queue-delay-blocked-reason', $emptySentence)->assertMissing('@queue-call-next-reason')->assertDontSee($waitingSentence);
        $state = $page->script($describedBy);
        expect($state[0]['id'])->toBe('queue-delay-blocked-reason', "lebar {$width}: Jadwal mundur menunjuk kalimat tunggal")
            ->and($state[1]['id'])->toBe($state[0]['id'], "lebar {$width}: Panggil berikutnya menunjuk id yang sama")
            ->and($state[0]['text'])->toBe($emptySentence)
            ->and($state[0]['disabled'])->toBeTrue()->and($state[1]['disabled'])->toBeTrue()
            ->and($page->script($slot)['fits'])->toBeTrue("lebar {$width}: ruang keterangan memuat kalimat tunggal");

        // Satu pasien Terdaftar, tidak ada yang menunggu: perilaku lama.
        $page = queuePage("?session_id={$withWaiting->id}", $width)->assertSeeIn('@queue-call-next-reason', $waitingSentence)->assertMissing('@queue-delay-blocked-reason');
        $state = $page->script($describedBy);
        expect($state[0]['id'])->toBeNull()->and($state[0]['disabled'])->toBeFalse()
            ->and($state[1]['id'])->toBe('queue-call-next-reason')->and($state[1]['text'])->toBe($waitingSentence);

        // Hanya pasien Selesai: bukan sesi kosong, dua kalimat seperti semula.
        $page = queuePage("?session_id={$onlyCompleted->id}", $width)->assertSeeIn('@queue-call-next-reason', $waitingSentence)->assertSeeIn('@queue-delay-blocked-reason', $emptySentence);
        $state = $page->script($describedBy);
        expect($state[0]['id'])->toBe('queue-delay-blocked-reason')->and($state[1]['id'])->toBe('queue-call-next-reason')
            ->and($page->script($slot)['fits'])->toBeTrue("lebar {$width}: dua kalimat tetap muat");
    }
});

it('D-715, design/03-layout-navigation.md §5 butir 5, design/04-components/01-buttons-forms.md §11: ponsel 390px — kedua tombol bertumpuk selebar wadah dengan Panggil berikutnya di atas, keterangan di bawah keduanya; 768 dan 1440px satu baris dengan Jadwal mundur di kiri', function () {
    $session = queueSession(queueFixture());
    queueRow($session, AppointmentStatus::Registered, 1, 'Ani Lestari');
    $measure = <<<'JS'
        () => {
            const rect = (selector) => document.querySelector(selector)?.getBoundingClientRect() ?? null;
            const box = (selector) => { const r = rect(selector); return { top: r.top, bottom: r.bottom, left: r.left, right: r.right, width: r.width, height: r.height }; };

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                open: box('[data-test="queue-delay-open"]'),
                callNext: box('[data-test="queue-call-next"]'),
                reason: box('[data-test="queue-call-next-reason"]'),
                card: box('[data-test="queue-header"]'),
                domOrder: document.querySelector('[data-test="queue-delay-open"]').compareDocumentPosition(document.querySelector('[data-test="queue-call-next"]')) === Node.DOCUMENT_POSITION_FOLLOWING,
            };
        }
        JS;

    $page = null;
    foreach ([[390, 844], [768, 1024], [1440, 900]] as [$width, $height]) {
        $page = ($page ?? visit('/staff/queue'))->resize($width, $height)->refresh()->assertNoJavaScriptErrors()->assertPresent('@queue-delay-open');
        $m = $page->script($measure);
        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['domOrder'])->toBeTrue("lebar {$width}: urutan kode Jadwal mundur lalu Panggil berikutnya")
            ->and($m['open']['height'])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}: tinggi Jadwal mundur")
            ->and($m['callNext']['height'])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}: tinggi Panggil berikutnya")
            ->and($m['reason']['top'])->toBeGreaterThanOrEqual(max($m['open']['bottom'], $m['callNext']['bottom']) - 1, "lebar {$width}: keterangan di bawah kedua tombol");
        if ($width < 768) {
            expect($m['callNext']['width'])->toBeGreaterThan(300, "lebar {$width}: Panggil berikutnya selebar wadah")
                ->and(abs($m['callNext']['width'] - $m['open']['width']))->toBeLessThanOrEqual(1, "lebar {$width}: kedua tombol sama lebar")
                ->and($m['callNext']['bottom'])->toBeLessThanOrEqual($m['open']['top'] + 1, "lebar {$width}: Panggil berikutnya di atas dan tidak bertumpang tindih")
                ->and($m['callNext']['right'])->toBeLessThanOrEqual($m['card']['right'] + 1, "lebar {$width}: di dalam kartu header");
        } else {
            expect(abs($m['open']['top'] - $m['callNext']['top']))->toBeLessThanOrEqual(1, "lebar {$width}: satu baris")
                ->and($m['open']['right'])->toBeLessThanOrEqual($m['callNext']['left'] + 1, "lebar {$width}: Jadwal mundur di kiri");
        }
    }
});

// Pop-up "Kirim pemberitahuan" sesudah jadwal mundur disimpan: domains/09-notifications/ui.md §3.3 dan spec.md §4.11, D-938, D-939, domains/05-queue/ui.md §3.
// Data tetap: sesi drg. Rina Wijaya Senin 28 Desember 2026 pukul 09.00–12.00 WIB, jam server dan peramban dibekukan 09.10 WIB, empat pasien belum dilayani.
const DELAY_WHATSAPP_TOAST = 'Pemberitahuan jadwal mundur dimasukkan ke antrean untuk 4 pasien.';
const DELAY_WHATSAPP_STALE = 'Jadwal mundur sudah diubah atau tidak aktif lagi, jadi pemberitahuan ini tidak dikirim.';
const DELAY_WHATSAPP_TITLE = 'Kirim pemberitahuan ke 4 pasien yang belum dilayani?';

/** @return array{0: DoctorBranch, 1: AppointmentSession} praktik dan sesi dengan empat pasien bernomor HP (Terdaftar, Terlambat, Menunggu, Terdaftar). */
function delayWhatsappFixture(): array
{
    Queue::fake();
    test()->travelTo(CarbonImmutable::parse('2026-12-28 02:10:00', 'UTC'));
    $practice = queueFixture();
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => '2026-12-28 02:00:00', 'ends_at' => '2026-12-28 05:00:00', 'capacity' => 10,
    ]);
    foreach ([
        [AppointmentStatus::Registered, 'Ani Lestari', []],
        [AppointmentStatus::Late, 'Budi Santoso', []],
        [AppointmentStatus::Waiting, 'Cici Rahma', ['checked_in_at' => now()]],
        [AppointmentStatus::Registered, 'Dodi Pratama', []],
    ] as $index => [$status, $name, $attributes]) {
        $row = queueRow($session, $status, $index + 1, $name, $attributes);
        $row->patient->update(['phone' => '628123456780'.($index + 1), 'account_user_id' => null]);
    }

    return [$practice, $session];
}

/** Halaman Antrean dengan jam peramban dibekukan di jam server (28 Des 2026 09.10 WIB). */
function delayWhatsappPage(int $width = 1440, int $height = 900): mixed
{
    $page = queuePage('', $width);
    $page->resize($width, $height);
    freezeBrowserDate($page, CarbonImmutable::parse('2026-12-28 02:10:00', 'UTC'));

    return $page;
}

/** Simpan jadwal mundur `$minutes` menit dengan keyboard saja; berhenti saat pop-up pemberitahuan terbuka. `$edit`: lewat "Ubah" (menit lama diganti). */
function delayWhatsappSave(mixed $page, int $minutes, bool $edit = false): mixed
{
    tabUntilFocused($page, $edit ? 'queue-delay-edit' : 'queue-delay-open');
    $page->keys('html > body', ['Enter'])->assertScript(DELAY_DIALOG_SETTLED, true);
    if ($edit) {
        $page->keys('html > body', ['End', 'Backspace', 'Backspace', ...str_split((string) $minutes)]);
    } else {
        $page->keys('html > body', [...str_split((string) $minutes), 'Tab', 'Enter'])
            ->assertPresent('[role="listbox"]')
            ->keys('[role="option"]:has-text("Dokter terlambat datang")', ['Enter'])
            ->assertMissing('[role="listbox"]')
            ->assertScript('document.activeElement.id', 'reason');
    }
    tabUntilFocused($page, 'session-delay-save');

    return $page->keys('html > body', ['Enter'])->assertMissing(DELAY_DIALOG)->assertScript(SESSION_DELAY_WHATSAPP_DIALOG_SETTLED, true);
}

it('PK-45, D-938, domains/09-notifications/ui.md §3.3, D-114: keyboard saja — pop-up terbuka dengan fokus di judul, Enter dua kali tidak mengirim, Tab pertama ke tombol, Kirim → toast, baris kaitan, fokus ke "Ubah"', function () {
    [, $session] = delayWhatsappFixture();
    $focused = 'document.activeElement.dataset.test';

    $page = delayWhatsappPage();
    delayWhatsappSave($page, 40)
        ->assertSee('Jadwal mundur disimpan.')
        ->assertSeeIn(SESSION_DELAY_WHATSAPP_DIALOG, DELAY_WHATSAPP_TITLE)
        ->assertSeeIn(SESSION_DELAY_WHATSAPP_DIALOG, 'Pasien menerima perkiraan menit mundur lewat WhatsApp, tanpa alasan.')
        ->assertScript($focused, 'session-delay-whatsapp-title')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        // Enter ganda cepat tepat sesudah Simpan tidak boleh mengirim pesan yang tidak bisa ditarik.
        ->keys('html > body', ['Enter', 'Enter'])
        ->assertPresent(SESSION_DELAY_WHATSAPP_DIALOG)
        ->assertScript($focused, 'session-delay-whatsapp-title')
        ->keys('html > body', ['Tab'])
        ->assertScript($focused, 'session-delay-whatsapp-skip')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect(AppointmentWhatsappMessage::query()->count())->toBe(0);

    $page->keys('html > body', ['Tab'])->assertScript($focused, 'session-delay-whatsapp-send')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertSee(DELAY_WHATSAPP_TOAST)
        ->assertMissing(SESSION_DELAY_WHATSAPP_DIALOG)
        ->assertScript($focused, 'queue-delay-edit')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect(AppointmentWhatsappMessage::query()->count())->toBe(4)
        ->and($session->refresh()->delay_minutes)->toBe(40);
});

it('PK-45, D-938: "Jangan kirim" dan Esc menutup tanpa baris kaitan, tanda tetap tersimpan, fokus kembali ke "Ubah"', function () {
    [, $session] = delayWhatsappFixture();
    $focused = 'document.activeElement.dataset.test';

    $page = delayWhatsappPage();
    delayWhatsappSave($page, 40);
    tabUntilFocused($page, 'session-delay-whatsapp-skip');
    $page->keys('html > body', ['Enter'])->assertMissing(SESSION_DELAY_WHATSAPP_DIALOG)->assertScript($focused, 'queue-delay-edit');

    expect(AppointmentWhatsappMessage::query()->count())->toBe(0)
        ->and($session->refresh()->delay_minutes)->toBe(40);

    // Menit berubah lagi (55): pop-up terbuka lagi; Esc berarti tidak mengirim.
    delayWhatsappSave($page, 55, edit: true)->keys('html > body', ['Escape'])
        ->assertMissing(SESSION_DELAY_WHATSAPP_DIALOG)->assertScript($focused, 'queue-delay-edit');

    expect(AppointmentWhatsappMessage::query()->count())->toBe(0)
        ->and($session->refresh()->delay_minutes)->toBe(55);
});

it('PK-45, D-938: klik peramban nyata di luar kotak pop-up (pojok overlay) tidak menutupnya dan tidak mengirim', function () {
    delayWhatsappFixture();

    $page = delayWhatsappPage(390, 844);
    delayWhatsappSave($page, 40)->assertScript(SESSION_DELAY_WHATSAPP_DIALOG_SETTLED, true);

    // Titik (8, 8) ada di overlay dan di luar kotak dialog; klik mouse sungguhan (gerak, tekan, lepas), bukan dispatchEvent.
    expect($page->script('() => { const r = document.querySelector(\'[data-test="session-delay-whatsapp-dialog"]\').getBoundingClientRect(); return document.elementFromPoint(8, 8)?.dataset.slot === "dialog-overlay" && (r.left > 8 || r.top > 8); }'))->toBeTrue();
    calPlaywright($page, 'mouseMove', ['x' => 8, 'y' => 8, 'steps' => 1]);
    calPlaywright($page, 'mouseDown', ['button' => 'left', 'clickCount' => 1]);
    calPlaywright($page, 'mouseUp', ['button' => 'left', 'clickCount' => 1]);

    $page->assertScript(SESSION_DELAY_WHATSAPP_DIALOG_SETTLED, true)->assertSeeIn(SESSION_DELAY_WHATSAPP_DIALOG, DELAY_WHATSAPP_TITLE);

    expect(AppointmentWhatsappMessage::query()->count())->toBe(0);
});

it('PK-45, D-938, design/03-layout-navigation.md §6, design/06-accessibility.md §Target sentuh, NFR-01 K1 (D-111): 390/768/1440 — pop-up tanpa scroll mendatar, tombol 44/40px, "Kirim" di atas di ponsel dan sejajar kanan mulai 640px, lebar ≤480px', function () {
    [, $session] = delayWhatsappFixture();
    $measure = <<<'JS'
        () => {
            const dialog = document.querySelector('[data-test="session-delay-whatsapp-dialog"]');
            const rect = dialog.getBoundingClientRect();
            const box = (id) => document.querySelector('[data-test="' + id + '"]').getBoundingClientRect();
            const skip = box('session-delay-whatsapp-skip');
            const send = box('session-delay-whatsapp-send');

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                inside: rect.left >= 0 && rect.right <= window.innerWidth && rect.top >= 0 && rect.bottom <= window.innerHeight,
                width: Math.round(rect.width),
                scrolls: dialog.scrollWidth > dialog.clientWidth + 1,
                heights: [Math.round(skip.height), Math.round(send.height)],
                stacked: send.bottom <= skip.top + 1,
                sameRow: Math.abs(send.top - skip.top) <= 1 && send.left > skip.left,
                rightAligned: send.right > rect.left + rect.width / 2,
                clipped: [...dialog.querySelectorAll('h2, p, button')].filter((el) => el.scrollWidth > el.clientWidth + 1).length,
            };
        }
        JS;

    $ringMeasure = <<<'JS'
        () => {
            const title = document.querySelector('[data-test="session-delay-whatsapp-title"]').getBoundingClientRect();
            const close = document.querySelector('[data-test="session-delay-whatsapp-dialog"] > button').getBoundingClientRect();
            const grow = 4;
            const style = getComputedStyle(document.activeElement);

            return {
                defaultOutline: style.outlineStyle !== 'none' && ! /rgba\(0, 0, 0, 0\)|transparent/.test(style.outlineColor),
                overlaps: title.left - grow < close.right && title.right + grow > close.left && title.top - grow < close.bottom && title.bottom + grow > close.top,
            };
        }
        JS;

    $page = null;
    foreach ([[390, 844], [768, 1024], [1440, 900]] as [$width, $height]) {
        $touch = $width < 768 ? 44 : 40;
        queueClearDelay($session->refresh());
        $page = ($page ?? delayWhatsappPage($width, $height))->resize($width, $height)->refresh()->assertNoJavaScriptErrors()->assertPresent('@queue-delay-open');
        $page->click('@queue-delay-open')->assertScript(DELAY_DIALOG_SETTLED, true)
            ->fill('#minutes', '40')->click('#reason')->click('[role="option"]:has-text("Dokter terlambat datang")')
            ->click('@session-delay-save')->assertScript(SESSION_DELAY_WHATSAPP_DIALOG_SETTLED, true);

        // Judul berfokus (dibuka dengan klik): tanpa outline bawaan peramban. Kotak judul + offset 2px + lebar outline 2px tidak beririsan dengan tombol ×.
        $page->assertScript('document.activeElement.dataset.test', 'session-delay-whatsapp-title');
        $ring = $page->script($ringMeasure);
        expect($ring['defaultOutline'])->toBeFalse("lebar {$width}: tanpa outline bawaan saat dibuka dengan klik")
            ->and($ring['overlaps'])->toBeFalse("lebar {$width}: cincin fokus judul tidak beririsan dengan tombol ×");

        $m = $page->script($measure);
        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['inside'])->toBeTrue("lebar {$width}: pop-up di dalam layar")
            ->and($m['scrolls'])->toBeFalse("lebar {$width}: pop-up tanpa gulir samping")
            ->and($m['heights'])->toBe([$touch, $touch], "lebar {$width}: tinggi tombol")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: tanpa teks terpotong");
        if ($width < 640) {
            expect($m['stacked'])->toBeTrue("lebar {$width}: Kirim di atas Jangan kirim");
        } else {
            expect($m['sameRow'])->toBeTrue("lebar {$width}: dua tombol satu baris")
                ->and($m['rightAligned'])->toBeTrue("lebar {$width}: tombol rata kanan")
                ->and($m['width'])->toBeLessThanOrEqual(480, "lebar {$width}: pop-up ≤480px");
        }
        $page->keys('html > body', ['Escape'])->assertMissing(SESSION_DELAY_WHATSAPP_DIALOG);
    }
});

it('PK-45, D-931, D-938, D-939: kabar basi — petugas lain mengubah menit sesudah pop-up terbuka; Kirim menampilkan alert danger di dalam pop-up, tanpa baris kaitan, pop-up tetap terbuka', function () {
    [$practice, $session] = delayWhatsappFixture();

    $page = delayWhatsappPage();
    delayWhatsappSave($page, 40);
    app(SaveSessionDelay::class)->handle($session->refresh(), ['minutes' => 60, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false], $practice->doctor->user);
    tabUntilFocused($page, 'session-delay-whatsapp-send');
    $page->keys('html > body', ['Enter'])
        ->assertSeeIn('@session-delay-whatsapp-error', DELAY_WHATSAPP_STALE)
        ->assertAttribute('@session-delay-whatsapp-error', 'data-variant', 'danger')
        ->assertPresent(SESSION_DELAY_WHATSAPP_DIALOG)
        // Sesudah galat fokus kembali ke judul (sama dengan fokus awal), bukan tertinggal di kotak dialog; cincin token, tanpa outline bawaan.
        ->assertScript('document.activeElement.dataset.test', 'session-delay-whatsapp-title')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect(AppointmentWhatsappMessage::query()->count())->toBe(0);
});

it('PK-45, D-158, D-938: polling dua kali saat pop-up terbuka — pop-up tetap terbuka dengan N sama dan fokus tetap di judul', function () {
    [, $session] = delayWhatsappFixture();
    $focused = 'document.activeElement.dataset.test';
    $registered = 'document.querySelector(\'[data-test="queue-count-registered-value"]\').textContent';

    $page = delayWhatsappPage();
    delayWhatsappSave($page, 40)->assertScript($focused, 'session-delay-whatsapp-title');

    queueRow($session, AppointmentStatus::Registered, 5, 'Eko Prasetyo');
    $session->increment('queue_version');
    $page->assertScript($registered, '3');
    queueRow($session, AppointmentStatus::Registered, 6, 'Fani Utami');
    $session->increment('queue_version');
    $page->assertScript($registered, '4')
        ->assertPresent(SESSION_DELAY_WHATSAPP_DIALOG)
        ->assertSeeIn('@session-delay-whatsapp-title', DELAY_WHATSAPP_TITLE)
        ->assertScript($focused, 'session-delay-whatsapp-title');
});

it('PK-45, D-938, domains/09-notifications/spec.md §4.11 butir 1: ubah alasan saja (menit tetap 40) — tanpa pop-up, fokus ke "Ubah", tanpa baris kaitan', function () {
    [, $session] = delayWhatsappFixture();
    $focused = 'document.activeElement.dataset.test';

    $page = delayWhatsappPage();
    delayWhatsappSave($page, 40)->keys('html > body', ['Escape'])->assertMissing(SESSION_DELAY_WHATSAPP_DIALOG)->assertScript($focused, 'queue-delay-edit');

    // "Ubah": menit tetap 40, hanya Alasan diganti ke "Pasien sebelumnya lama"; Simpan.
    $page->keys('html > body', ['Enter'])
        ->assertScript(DELAY_DIALOG_SETTLED, true)
        ->assertScript('document.activeElement.value', '40')
        ->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.id', 'reason')
        ->keys('html > body', ['Enter'])
        ->assertPresent('[role="listbox"]')
        ->keys('[role="option"]:has-text("Pasien sebelumnya lama")', ['Enter'])
        ->assertMissing('[role="listbox"]')
        ->assertSeeIn('#reason', 'Pasien sebelumnya lama');
    tabUntilFocused($page, 'session-delay-save');
    $page->keys('html > body', ['Enter'])
        ->assertSee('Jadwal mundur disimpan.')
        ->assertMissing(DELAY_DIALOG)
        ->assertScript('() => document.querySelectorAll(\'[role="dialog"]\').length === 0', true)
        ->assertMissing(SESSION_DELAY_WHATSAPP_DIALOG)
        ->assertScript($focused, 'queue-delay-edit')
        ->assertSeeIn('@queue-delay-reason', 'Pasien sebelumnya lama');

    expect($session->refresh()->delay_minutes)->toBe(40)
        ->and($session->delay_reason)->toBe(SessionDelayReason::PreviousPatientLong)
        ->and(AppointmentWhatsappMessage::query()->count())->toBe(0);
});
