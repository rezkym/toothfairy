<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * BOOK-10, PRD §11.2; halaman `staff/appointments/show` (design/06 §4 [D-28], design/03 §2.1/§5, design/04
 * §1/§3/§4/§5.1/§8.1/§9.4, design/07 §2/§3/§4/§5; teks dan pola D-142 + Keputusan USER 11 Nov 2026 (a) nilai kartu
 * berwarna teks utama 14px, (b) <1024px judul top bar "Pendaftaran" dan nomor BK lengkap di badan halaman). Props, 403/404,
 * dan whitelist sudah dibuktikan `Feature/Appointments/StaffAppointmentShowTest` (D-141) dan tiap komponen oleh Vitest
 * (`staff-appointment-*.test.tsx`, `staff-cancel-appointment-dialog.test.tsx`); di sini hanya yang butuh browser: judul,
 * h1, breadcrumb, isi di zona cabang, alert, state kosong, alur batal + dialog alasan wajib, keputusan (a)/(b), keyboard
 * D-114, K1 390/768/1440 (08 §3 [D-111]). Tombol "Ubah jadwal" = MT-T4.7-02; tautan dari antrean = MT-T5.1-03: tidak diuji
 * di sini. Tautan dari sheet persetujuan diuji di `AppointmentApprovalFlowTest`.
 */
const STAFF_DETAIL_HEADER = '[data-test="appointment-detail-header"]';
const STAFF_DETAIL_HISTORY = '[data-test="appointment-history"]';
const STAFF_DETAIL_TRIGGER = '[data-test="cancel-appointment-button"]';
const STAFF_DETAIL_DIALOG = '[data-test="cancel-appointment-dialog"]';

/**
 * Dokter pemilik praktik di satu cabang WIB, masuk sebagai petugas; mengembalikan praktiknya. `$asAssistant`: masuk sebagai
 * asisten dokter itu (D-266: "Ubah jadwal" hanya untuk yang boleh mengubah jadwal, bukan dokter).
 */
function staffDetailFixture(string $doctorName = 'drg. Rina Wijaya', string $branchName = 'Cabang Utama', bool $asAssistant = false): DoctorBranch
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $staff->doctor->update(['display_name' => $doctorName]);
    $branch = Branch::factory()->create(['name' => $branchName, 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($asAssistant ? User::factory()->assistantOf($staff->doctor, $branch)->withCurrentConsent()->create() : $staff);

    return $practice;
}

/** Pendaftaran pasien `$name` di sesi `$daysAhead` hari lagi (lokal cabang) pukul 08.00, empat jam. */
function staffDetailBooking(DoctorBranch $practice, AppointmentStatus $status, array $attributes = [], int $daysAhead = 2, string $name = 'Dodi Pemilik', ?string $rm = null): Appointment
{
    $startsAt = CarbonImmutable::parse(CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->format('Y-m-d').' 08:00', 'Asia/Jakarta')->utc();
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
    ]);

    return Appointment::factory()->create([
        'patient_id' => Patient::factory()->create(array_filter(['name' => $name, 'medical_record_number' => $rm]))->id,
        'appointment_session_id' => $session->id, 'status' => $status,
        'queue_number' => in_array($status, [AppointmentStatus::PendingApproval, AppointmentStatus::Rejected], true) ? null : 7,
        ...$attributes,
    ]);
}

/** Kejadian perubahan status pada waktu UTC tetap (tampil "9 Nov 2026, 10.15 WIB" untuk 03.15 UTC). */
function staffDetailEvent(Appointment $appointment, AppointmentStatus $to, string $utc, ?string $reason = null): AppointmentEvent
{
    return AppointmentEvent::factory()->create([
        'appointment_id' => $appointment->id, 'to_status' => $to, 'reason' => $reason, 'occurred_at' => CarbonImmutable::parse($utc, 'UTC'),
    ]);
}

function staffDetailPage(Appointment $appointment, int $width = 1440, int $height = 900): mixed
{
    return visit("/staff/appointments/{$appointment->id}")->resize($width, $height)->refresh()->assertNoJavaScriptErrors();
}

/** "Selasa, 10 November 2026" untuk sesi `$daysAhead` hari lagi (design/07 §3). */
function staffDetailDateText(int $daysAhead): string
{
    return CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->locale('id')->translatedFormat('l, j F Y');
}

it('BOOK-10, design/06 §4 [D-28, D-142]: judul, h1, breadcrumb, badge, nomor antrean, lima kartu info zona cabang, riwayat berurutan', function () {
    $practice = staffDetailFixture();
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered, ['reference_number' => 'BK-20261110-0042'], rm: 'RM-2036-00012');
    $first = staffDetailEvent($appointment, AppointmentStatus::PendingApproval, '2026-11-09 03:15:00');
    $second = staffDetailEvent($appointment, AppointmentStatus::Registered, '2026-11-09 05:30:00');

    $page = staffDetailPage($appointment)
        ->assertTitleContains('Pendaftaran BK-20261110-0042')
        ->assertScript("document.querySelector('main h1').textContent", 'Pendaftaran BK-20261110-0042')
        ->assertSeeIn('nav[aria-label="breadcrumb"] a[href="/staff/dashboard"]', 'Beranda')
        ->assertSeeIn('nav[aria-label="breadcrumb"] [aria-current="page"]', 'Pendaftaran')
        ->assertSeeIn(STAFF_DETAIL_HEADER.' [data-slot="badge"]', 'Terdaftar')
        ->assertSeeIn('@queue-number', 'Nomor antrean')
        ->assertSeeIn('@queue-number-value', '7')
        ->assertSeeIn('@appointment-info-value-patient', 'Dodi Pemilik')
        ->assertSeeIn('@appointment-info-value-patient', 'No. RM RM-2036-00012')
        ->assertSeeIn('@appointment-info-value-doctor', 'drg. Rina Wijaya')
        ->assertSeeIn('@appointment-info-value-branch', 'Cabang Utama')
        ->assertSeeIn('@appointment-info-value-session', staffDetailDateText(2))
        ->assertSeeIn('@appointment-info-value-session', '08.00–12.00 WIB')
        ->assertSeeIn('@appointment-info-value-source', 'Online')
        ->assertSeeIn(STAFF_DETAIL_HISTORY.' h2', 'Riwayat status')
        ->assertSeeIn("@appointment-event-{$first->id}", 'Menunggu Persetujuan')
        ->assertSeeIn("@appointment-event-{$first->id}", '9 Nov 2026, 10.15 WIB')
        ->assertSeeIn("@appointment-event-{$second->id}", 'Terdaftar')
        ->assertSeeIn("@appointment-event-{$second->id}", '9 Nov 2026, 12.30 WIB');

    expect($page->script('() => [...document.querySelectorAll(\''.STAFF_DETAIL_HISTORY.' li\')].map((li) => li.dataset.test)'))
        ->toBe(["appointment-event-{$first->id}", "appointment-event-{$second->id}"])
        ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1)
        // Halaman tidak ada di menu sidebar (design/03 §2.1): tidak ada item menu yang aktif untuknya.
        ->and($page->script('() => document.querySelectorAll(\'[data-sidebar="menu-button"][data-active="true"]\').length'))->toBe(0)
        // Alasan kosong → tak ada alert.
        ->and($page->script('() => document.querySelectorAll(\'main [data-slot="alert"]\').length'))->toBe(0);
});

it('BOOK-10, design/06 §4, design/04 §10: menunggu persetujuan → nomor antrean "—" dan tombol batal; tanpa riwayat → kalimat kosong, bingkai tetap', function () {
    $practice = staffDetailFixture();
    $appointment = staffDetailBooking($practice, AppointmentStatus::PendingApproval);

    staffDetailPage($appointment)
        ->assertSeeIn('@queue-number', 'Nomor antrean')
        ->assertSeeIn('@queue-number-value', '—')
        ->assertSeeIn(STAFF_DETAIL_HEADER.' [data-slot="badge"]', 'Menunggu Persetujuan')
        ->assertSeeIn(STAFF_DETAIL_TRIGGER, 'Batalkan pendaftaran')
        ->assertSeeIn(STAFF_DETAIL_HISTORY.' h2', 'Riwayat status')
        ->assertSeeIn(STAFF_DETAIL_HISTORY, 'Belum ada riwayat status.')
        ->assertMissing(STAFF_DETAIL_HISTORY.' ol');
});

it('BOOK-10, design/04 §4 [D-142 butir 4]: alasan ditolak (danger), alasan dibatalkan (info), permintaan ubah jadwal menunggu (info) lengkap dengan teks', function () {
    $practice = staffDetailFixture();

    $rejected = staffDetailBooking($practice, AppointmentStatus::Rejected, ['rejection_reason' => 'Jadwal dokter berubah.']);
    $page = staffDetailPage($rejected)
        ->assertSeeIn('@appointment-notice-rejected', 'Pendaftaran ditolak')
        ->assertSeeIn('@appointment-notice-rejected', 'Jadwal dokter berubah.')
        ->assertSeeIn('@queue-number-value', '—')
        ->assertMissing(STAFF_DETAIL_TRIGGER);
    expect($page->script('() => document.querySelector(\'[data-test="appointment-notice-rejected"]\').getAttribute("role")'))->toBe('alert');

    $cancelled = staffDetailBooking($practice, AppointmentStatus::Cancelled, ['cancellation_reason' => 'Sesi dibatalkan klinik.'], 3);
    $page = staffDetailPage($cancelled)
        ->assertSeeIn('@appointment-notice-cancelled', 'Pendaftaran dibatalkan')
        ->assertSeeIn('@appointment-notice-cancelled', 'Sesi dibatalkan klinik.')
        ->assertMissing(STAFF_DETAIL_TRIGGER);
    expect($page->script('() => document.querySelector(\'[data-test="appointment-notice-cancelled"]\').getAttribute("role")'))->toBe('status');

    $original = staffDetailBooking($practice, AppointmentStatus::Registered, [], 4);
    staffDetailBooking($practice, AppointmentStatus::PendingApproval, ['rescheduled_from_appointment_id' => $original->id], 5);
    staffDetailPage($original)
        ->assertSeeIn('@appointment-notice-pending-reschedule', 'Ada permintaan ubah jadwal yang menunggu persetujuan')
        ->assertSeeIn('@appointment-notice-pending-reschedule', 'Ubah jadwal ditahan sampai permintaan itu disetujui atau ditolak.');
});

it('design/06 §4 [Keputusan USER (a) 11 Nov 2026]: nilai kartu info berwarna teks utama (--foreground) 14px; label tetap 16px/600', function () {
    $practice = staffDetailFixture();
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered);

    $page = staffDetailPage($appointment);
    $style = $page->script(<<<'JS'
        () => {
            const probe = document.createElement('span');
            probe.className = 'text-foreground';
            document.body.append(probe);
            const foreground = getComputedStyle(probe).color;
            probe.remove();

            return ['patient', 'doctor', 'branch', 'session', 'source'].map((key) => {
                const value = getComputedStyle(document.querySelector(`[data-test="appointment-info-value-${key}"]`));
                const label = getComputedStyle(document.querySelector(`[data-test="appointment-info-${key}"] h3`));

                return [value.color === foreground, value.fontSize, label.fontSize, label.fontWeight];
            });
        }
        JS);

    expect($style)->toBe(array_fill(0, 5, [true, '14px', '16px', '600']));
});

it('design/03 §4, design/06 §4 [Keputusan USER (b) 11 Nov 2026]: <1024px judul top bar "Pendaftaran" dan nomor BK lengkap tepat di bawahnya; ≥1024px h1 di badan halaman', function () {
    $practice = staffDetailFixture();
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered, ['reference_number' => 'BK-20261110-0042']);

    $measure = <<<'JS'
        () => {
            const topH1 = document.querySelector('[data-test="app-top-bar"] h1');
            const reference = document.querySelector('[data-test="appointment-reference"]');
            const content = document.querySelector('[data-test="appointment-content"]');
            const visible = (el) => el !== null && el.getClientRects().length > 0;

            return {
                topTitle: topH1 ? topH1.textContent : null,
                referenceVisible: visible(reference),
                referenceText: reference ? reference.textContent : null,
                referenceClipped: reference ? reference.scrollWidth > reference.clientWidth + 1 : null,
                referenceInsideScreen: reference ? reference.getBoundingClientRect().right <= window.innerWidth : null,
                referenceFirst: reference ? reference.getBoundingClientRect().top - content.getBoundingClientRect().top < 4 : null,
                bodyH1Visible: visible(document.querySelector('main h1')),
            };
        }
        JS;

    foreach ([390, 768] as $width) {
        $m = staffDetailPage($appointment, $width)->script($measure);

        expect($m)->toBe([
            'topTitle' => 'Pendaftaran', 'referenceVisible' => true, 'referenceText' => 'BK-20261110-0042',
            'referenceClipped' => false, 'referenceInsideScreen' => true, 'referenceFirst' => true, 'bodyH1Visible' => false,
        ], "lebar {$width}");
    }

    $m = staffDetailPage($appointment, 1440)->script($measure);
    expect($m['topTitle'])->toBeNull()
        ->and($m['referenceVisible'])->toBeFalse()
        ->and($m['bodyH1Visible'])->toBeTrue();
});

it('BOOK-10, D-142 butir 1, design/04 §1/§8.1: Terdaftar — tombol outline merah, dialog menyebut pasien, alasan wajib (galat di bawah field), sukses → toast + status Dibatalkan + alasan tampil + fokus ke wadah konten', function () {
    $practice = staffDetailFixture();
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered);

    $page = staffDetailPage($appointment)
        ->assertSeeIn(STAFF_DETAIL_TRIGGER, 'Batalkan pendaftaran');

    // Pemicu di halaman = outline bertuliskan merah (--danger-foreground), bukan isi merah (design/04 §1).
    $style = $page->script(<<<'JS'
        () => {
            const probe = document.createElement('span');
            probe.className = 'text-danger-foreground';
            document.body.append(probe);
            const expected = getComputedStyle(probe).color;
            probe.remove();
            const style = getComputedStyle(document.querySelector('[data-test="cancel-appointment-button"]'));

            return { textIsDanger: style.color === expected, border: style.borderTopWidth, borderStyle: style.borderTopStyle };
        }
        JS);
    expect($style)->toBe(['textIsDanger' => true, 'border' => '1px', 'borderStyle' => 'solid']);

    $page->click(STAFF_DETAIL_TRIGGER)
        ->assertPresent(STAFF_DETAIL_DIALOG)
        ->assertSeeIn(STAFF_DETAIL_DIALOG, 'Batalkan pendaftaran Dodi Pemilik?')
        ->assertSeeIn(STAFF_DETAIL_DIALOG, 'Pemilik akun pasien akan menerima notifikasi beserta alasannya.')
        ->assertSeeIn('label[for="cancellation_reason"]', 'Alasan pembatalan')
        ->assertAttribute('#cancellation_reason', 'maxlength', '255')
        ->assertSeeIn('@cancel-appointment-back', 'Kembali')
        ->assertSeeIn('@cancel-appointment-confirm', 'Batalkan pendaftaran')
        ->assertScript('document.activeElement.dataset.test', 'cancel-appointment-back')
        // Alasan wajib: kirim kosong → galat di bawah field, fokus ke field, dialog tetap terbuka, tanpa toast ganda.
        ->click('@cancel-appointment-confirm')
        ->assertSeeIn('#cancellation_reason-error', 'Alasan pembatalan wajib diisi.')
        ->assertAttribute('#cancellation_reason', 'aria-invalid', 'true')
        ->assertAttribute('#cancellation_reason', 'aria-describedby', 'cancellation_reason-hint cancellation_reason-error')
        ->assertScript('document.activeElement.id', 'cancellation_reason')
        ->assertPresent(STAFF_DETAIL_DIALOG)
        ->assertMissing('[data-sonner-toast]');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered);

    $page->fill('#cancellation_reason', 'Dokter berhalangan hadir')
        ->click('@cancel-appointment-confirm')
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Dodi Pemilik dibatalkan.')
        ->assertMissing(STAFF_DETAIL_DIALOG)
        ->assertMissing(STAFF_DETAIL_TRIGGER)
        ->assertMissing('@appointment-actions')
        ->assertSeeIn(STAFF_DETAIL_HEADER.' [data-slot="badge"]', 'Dibatalkan')
        ->assertSeeIn('@appointment-notice-cancelled', 'Dokter berhalangan hadir')
        // Pemicu hilang setelah status berubah → fokus ke wadah konten halaman, bukan jatuh ke body.
        ->assertScript('document.activeElement.dataset.test', 'appointment-content');

    $fresh = $appointment->fresh();
    expect($fresh->status)->toBe(AppointmentStatus::Cancelled)
        ->and($fresh->cancellation_reason)->toBe('Dokter berhalangan hadir');
});

it('BOOK-10, design/06 §4: status di luar daftar boleh batal (Selesai, Sedang dilayani, Tidak hadir) → tanpa tombol dan tanpa blok aksi', function () {
    $practice = staffDetailFixture();

    // Satu sesi per hari (unik dokter + waktu mulai): hari berbeda per status.
    foreach ([AppointmentStatus::Completed, AppointmentStatus::InService, AppointmentStatus::NoShow] as $day => $status) {
        staffDetailPage(staffDetailBooking($practice, $status, [], 2 + $day))
            ->assertMissing(STAFF_DETAIL_TRIGGER)
            ->assertMissing('@appointment-actions');
    }

    // Menunggu dan Terlambat boleh dibatalkan petugas tanpa batas waktu (D-141).
    foreach ([AppointmentStatus::Waiting, AppointmentStatus::Late] as $day => $status) {
        staffDetailPage(staffDetailBooking($practice, $status, [], 6 + $day))->assertPresent(STAFF_DETAIL_TRIGGER);
    }
});

it('BOOK-10, design/04 §9.4: galat 422 status tampil sebagai alert di dalam dialog (tanpa toast), dialog tetap terbuka; setelah ditutup halaman memuat ulang keadaan terbaru dan fokus ke wadah konten', function () {
    $practice = staffDetailFixture();
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered);

    $page = staffDetailPage($appointment)->click(STAFF_DETAIL_TRIGGER)->assertPresent(STAFF_DETAIL_DIALOG);

    // Pendaftaran diselesaikan oleh pihak lain setelah halaman dimuat → saat dikirim, server menolak.
    $appointment->update(['status' => AppointmentStatus::Completed]);

    $page->fill('#cancellation_reason', 'Salah input')
        ->click('@cancel-appointment-confirm')
        ->assertPresent('@cancel-error')
        ->assertPresent(STAFF_DETAIL_DIALOG)
        ->assertMissing('[data-sonner-toast]');
    expect($page->script('() => document.querySelector(\'[data-test="cancel-error"]\').getAttribute("role")'))->toBe('alert')
        ->and($page->script('() => document.querySelector(\'[data-test="cancel-error"]\').textContent.trim().length > 0'))->toBeTrue()
        ->and($appointment->fresh()->status)->toBe(AppointmentStatus::Completed);

    $page->click('@cancel-appointment-back')
        ->assertMissing(STAFF_DETAIL_DIALOG)
        ->assertSeeIn(STAFF_DETAIL_HEADER.' [data-slot="badge"]', 'Selesai')
        ->assertMissing(STAFF_DETAIL_TRIGGER)
        ->assertScript('document.activeElement.dataset.test', 'appointment-content');
});

it('D-114, design/04 §8.1, design/07 §5: keyboard — pemicu fokus + cincin, Enter membuka dialog, fokus awal "Kembali" dan terkurung, Esc menutup dan fokus kembali ke pemicu tanpa mengubah data', function () {
    $practice = staffDetailFixture();
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered);

    $page = staffDetailPage($appointment);
    $page->script('() => document.querySelector(\'[data-test="cancel-appointment-button"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys(STAFF_DETAIL_TRIGGER, ['Enter'])
        ->assertPresent(STAFF_DETAIL_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'cancel-appointment-back')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    for ($presses = 0; $presses < 6; $presses++) {
        $page->keys(STAFF_DETAIL_DIALOG, ['Tab']);
        $page->assertScript('document.querySelector(\'[data-test="cancel-appointment-dialog"]\').contains(document.activeElement)', true);
    }

    foreach (['#cancellation_reason', '[data-test="cancel-appointment-confirm"]', '[data-test="cancel-appointment-back"]'] as $selector) {
        $page->script("() => document.querySelector('{$selector}').focus()");
        $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    }

    $page
        // Escape yang ditekan saat dialog masih beranimasi tidak menutupnya (D-111 b): tunggu animasi selesai.
        ->assertScript('document.querySelector(\'[data-test="cancel-appointment-dialog"]\').getAnimations().length === 0', true)
        ->keys(STAFF_DETAIL_DIALOG, ['Escape'])
        ->assertMissing(STAFF_DETAIL_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'cancel-appointment-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered);
});

it('NFR-01, design/03 §4/§5, design/04 §1/§3/§7.2/§8.1 K1: 390/768/1440 — tanpa scroll horizontal, satu h1 terlihat, kartu 1/2 kolom (kartu ke-5 selebar baris di ≥768px), angka antrean, tombol 44/40px, baris riwayat, dialog muat dengan nama panjang', function () {
    $practice = staffDetailFixture('drg. Rina Wijaya, Sp.KG(K) Konservasi Gigi dan Endodonsi', 'Cabang Utama Jalan Merdeka Raya Nomor Seratus Dua Puluh Tiga');
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered, [], 2, 'Muhammad Abdurrahman Al-Fatih Prasetyo Wicaksono Nugraha Santoso');
    staffDetailEvent($appointment, AppointmentStatus::PendingApproval, '2026-11-09 03:15:00');
    staffDetailEvent($appointment, AppointmentStatus::Registered, '2026-11-09 05:30:00', 'Disetujui petugas setelah pemeriksaan kuota sesi dan jadwal dokter pada hari yang sama.');
    staffDetailEvent($appointment, AppointmentStatus::Cancelled, '2026-11-09 06:45:00', 'Pasien berhalangan hadir karena ada keperluan keluarga mendadak.');

    $measure = <<<'JS'
        () => {
            const rect = (selector) => document.querySelector(selector).getBoundingClientRect();
            const cards = [...document.querySelectorAll('li[data-test^="appointment-info-"]')];
            const lefts = cards.map((card) => Math.round(card.getBoundingClientRect().left));
            const trigger = rect('[data-test="cancel-appointment-button"]');
            const queue = rect('[data-test="queue-number"]');
            const header = rect('[data-test="appointment-detail-header"]');
            const badge = document.querySelector('[data-test="appointment-detail-header"] [data-slot="badge"]');
            const rows = [...document.querySelectorAll('[data-test="appointment-history"] li')];
            const value = getComputedStyle(document.querySelector('[data-test="queue-number-value"]'));
            const dialog = document.querySelector('[data-test="cancel-appointment-dialog"]');
            const dialogRect = dialog ? dialog.getBoundingClientRect() : null;
            const back = dialog ? rect('[data-test="cancel-appointment-back"]') : null;
            const confirm = dialog ? rect('[data-test="cancel-appointment-confirm"]') : null;

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                h1Visible: [...document.querySelectorAll('h1')].filter((h) => h.getClientRects().length > 0).length,
                cardCount: cards.length,
                columns: new Set(lefts).size,
                sourceSpansRow: cards.length === 5 && cards[4].getBoundingClientRect().width > cards[1].getBoundingClientRect().width * 1.5,
                sameRowSameHeight: Math.round(cards[0].getBoundingClientRect().height) === Math.round(cards[1].getBoundingClientRect().height),
                queueBesideTitle: queue.left > header.left + header.width / 2 && queue.top < header.top + 60,
                queueSize: [value.fontSize, value.fontWeight, value.fontVariantNumeric.includes('tabular-nums')],
                badgeHeight: Math.round(badge.getBoundingClientRect().height),
                badgeNowrap: getComputedStyle(badge).whiteSpace,
                rowHeights: rows.map((row) => Math.round(row.getBoundingClientRect().height)),
                clipped: [...document.querySelectorAll('main [data-test]')].filter((el) => el.scrollWidth > el.clientWidth + 1).length,
                triggerHeight: Math.round(trigger.height),
                triggerWidth: Math.round(trigger.width),
                dialogInside: dialogRect === null ? null : dialogRect.left >= 0 && dialogRect.right <= window.innerWidth && dialogRect.top >= 0 && dialogRect.bottom <= window.innerHeight,
                dialogWidth: dialogRect === null ? null : Math.round(dialogRect.width),
                buttonHeights: back === null ? null : [Math.round(back.height), Math.round(confirm.height)],
                dialogClipped: dialog ? [...dialog.querySelectorAll('h2, p, button, label')].filter((el) => el.scrollWidth > el.clientWidth + 1).length : null,
            };
        }
        JS;

    foreach ([390, 768, 1440] as $width) {
        $phone = $width < 768;
        $wide = $width >= 768;
        $page = staffDetailPage($appointment, $width, 700);
        $m = $page->script($measure);

        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['h1Visible'])->toBe(1, "lebar {$width}: satu h1")
            ->and($m['cardCount'])->toBe(5, "lebar {$width}: lima kartu")
            ->and($m['columns'])->toBe($wide ? 2 : 1, "lebar {$width}: kolom kartu")
            ->and($m['sourceSpansRow'])->toBe($wide, "lebar {$width}: kartu Sumber selebar baris hanya ≥768px")
            ->and($wide ? $m['sameRowSameHeight'] : true)->toBeTrue("lebar {$width}: kartu sebaris sama tinggi (hanya bila dua kolom)")
            ->and($m['queueBesideTitle'])->toBe($wide, "lebar {$width}: posisi angka antrean")
            ->and($m['queueSize'])->toBe(['24px', '700', true], "lebar {$width}: angka antrean 24px/700 tabular-nums")
            ->and($m['badgeHeight'])->toBe(24, "lebar {$width}: badge 24px")
            ->and($m['badgeNowrap'])->toBe('nowrap', "lebar {$width}: badge tidak membungkus")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: tidak ada teks terpotong")
            ->and($m['triggerHeight'])->toBe($phone ? 44 : 40, "lebar {$width}: tinggi tombol batal")
            ->and(min($m['rowHeights']))->toBeGreaterThanOrEqual(64, "lebar {$width}: baris riwayat ≥64px")
            ->and(count($m['rowHeights']))->toBe(3, "lebar {$width}: tiga baris riwayat");
        if ($phone) {
            expect($m['triggerWidth'])->toBeGreaterThan(300, "lebar {$width}: tombol penuh lebar");
        } else {
            expect($m['triggerWidth'])->toBeLessThan(320, "lebar {$width}: tombol selebar isinya");
        }

        $page->click(STAFF_DETAIL_TRIGGER)->assertPresent(STAFF_DETAIL_DIALOG)
            ->assertScript('document.querySelector(\'[data-test="cancel-appointment-dialog"]\').getAnimations().length === 0', true)
            ->assertSeeIn(STAFF_DETAIL_DIALOG, 'Batalkan pendaftaran Muhammad Abdurrahman Al-Fatih Prasetyo Wicaksono Nugraha Santoso?');
        $m = $page->script($measure);

        expect($m['overflow'])->toBeFalse("lebar {$width}: dialog tanpa scroll horizontal")
            ->and($m['dialogInside'])->toBeTrue("lebar {$width}: dialog di dalam layar")
            ->and($m['dialogWidth'])->toBeLessThanOrEqual(480, "lebar {$width}: dialog maks 480px")
            ->and($m['buttonHeights'])->toBe($phone ? [44, 44] : [40, 40], "lebar {$width}: tinggi tombol dialog")
            ->and($m['dialogClipped'])->toBe(0, "lebar {$width}: tidak ada teks dialog terpotong");
    }
});

/*
 * Tombol "Ubah jadwal" petugas (MT-T4.7-02): design/06 §4 ("Ubah jadwal" sekunder → halaman booking mode ubah jadwal
 * [D-35]), 03-system-design §2.2 D-141 (`can_reschedule` = registered/late tanpa pengganti menunggu), D-143 butir 1.
 */
const STAFF_RESCHEDULE_LINK = '[data-test="reschedule-appointment-link"]';

it('BOOK-10, design/06 §4, D-141, D-143 butir 1: Terdaftar/Terlambat → tombol outline "Ubah jadwal" ke walk-in mode ubah jadwal; ubah jadwal ditahan dan status lain → tidak tampil [aktor dokter → asisten, D-266/D-267 a]', function () {
    $practice = staffDetailFixture(asAssistant: true);
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered);

    $page = staffDetailPage($appointment)
        ->assertSeeIn(STAFF_RESCHEDULE_LINK, 'Ubah jadwal')
        ->assertAttribute(STAFF_RESCHEDULE_LINK, 'href', "/staff/walk-in/create?reschedule_appointment_id={$appointment->id}");
    $style = $page->script(<<<'JS'
        () => {
            const style = getComputedStyle(document.querySelector('[data-test="reschedule-appointment-link"]'));
            const probe = document.createElement('span');
            probe.className = 'text-danger-foreground';
            document.body.append(probe);
            const danger = getComputedStyle(probe).color;
            probe.remove();

            return { border: style.borderTopWidth, textIsDanger: style.color === danger };
        }
        JS);
    expect($style)->toBe(['border' => '1px', 'textIsDanger' => false]);

    $page->click(STAFF_RESCHEDULE_LINK)
        ->assertPathIs('/staff/walk-in/create')
        ->assertScript("document.querySelector('main h1').textContent", 'Ubah jadwal');

    staffDetailPage(staffDetailBooking($practice, AppointmentStatus::Late, [], 3))->assertPresent(STAFF_RESCHEDULE_LINK);

    $original = staffDetailBooking($practice, AppointmentStatus::Registered, [], 4);
    staffDetailBooking($practice, AppointmentStatus::PendingApproval, ['rescheduled_from_appointment_id' => $original->id], 5);
    staffDetailPage($original)->assertPresent('@appointment-notice-pending-reschedule')
        ->assertMissing(STAFF_RESCHEDULE_LINK)
        ->assertPresent(STAFF_DETAIL_TRIGGER);

    foreach ([AppointmentStatus::PendingApproval, AppointmentStatus::Waiting, AppointmentStatus::Completed] as $day => $status) {
        staffDetailPage(staffDetailBooking($practice, $status, [], 6 + $day))->assertMissing(STAFF_RESCHEDULE_LINK);
    }
});

it('D-266: dokter tidak melihat tautan "Ubah jadwal" pada janji Terdaftar; "Batalkan pendaftaran" tetap ada', function () {
    $practice = staffDetailFixture();

    staffDetailPage(staffDetailBooking($practice, AppointmentStatus::Registered))->assertMissing(STAFF_RESCHEDULE_LINK)
        ->assertPresent(STAFF_DETAIL_TRIGGER);
});

it('D-114, design/07 §5: keyboard — "Ubah jadwal" fokus + cincin, Tab berikutnya ke tombol batal, Enter membuka halaman ubah jadwal [aktor dokter → asisten, D-266/D-267 a]', function () {
    $practice = staffDetailFixture(asAssistant: true);
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered);

    $page = staffDetailPage($appointment);
    $page->script('() => document.querySelector(\'[data-test="reschedule-appointment-link"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(STAFF_RESCHEDULE_LINK, ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'cancel-appointment-button');
    $page->script('() => document.querySelector(\'[data-test="reschedule-appointment-link"]\').focus()');
    $page->keys(STAFF_RESCHEDULE_LINK, ['Enter'])
        ->assertPathIs('/staff/walk-in/create')
        ->assertSeeIn('@reschedule-current', $appointment->reference_number);
});

it('NFR-01, design/06 §4 K1, D-142 butir 1, D-143 butir 1: 390/768/1440 — ponsel dua tombol bertumpuk penuh lebar; ≥768px satu baris selebar isinya; tinggi 44/40px; tidak menempel [aktor dokter → asisten, D-266/D-267 a]', function () {
    $practice = staffDetailFixture(asAssistant: true);
    $appointment = staffDetailBooking($practice, AppointmentStatus::Registered);

    foreach ([390, 768, 1440] as $width) {
        $phone = $width < 768;
        $m = staffDetailPage($appointment, $width, 700)->script(<<<'JS'
            () => {
                const link = document.querySelector('[data-test="reschedule-appointment-link"]').getBoundingClientRect();
                const cancel = document.querySelector('[data-test="cancel-appointment-button"]').getBoundingClientRect();

                return {
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                    heights: [Math.round(link.height), Math.round(cancel.height)],
                    stacked: link.bottom <= cancel.top + 1,
                    sameRow: Math.abs(link.top - cancel.top) < 1 && link.right <= cancel.left,
                    widths: [Math.round(link.width), Math.round(cancel.width)],
                    sticky: getComputedStyle(document.querySelector('[data-test="appointment-actions"]')).position === 'sticky',
                };
            }
            JS);

        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['heights'])->toBe($phone ? [44, 44] : [40, 40], "lebar {$width}: tinggi tombol")
            ->and($m['sticky'])->toBeFalse("lebar {$width}: tidak menempel");
        if ($phone) {
            expect($m['stacked'])->toBeTrue("lebar {$width}: bertumpuk")
                ->and($m['widths'][0])->toBe($m['widths'][1], "lebar {$width}: sama lebar (penuh)");
        } else {
            expect($m['sameRow'])->toBeTrue("lebar {$width}: satu baris, Ubah jadwal lebih dulu")
                ->and($m['widths'][0])->toBeLessThan(320, "lebar {$width}: selebar isinya");
        }
    }
});
