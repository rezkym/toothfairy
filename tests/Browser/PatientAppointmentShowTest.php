<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * BOOK-06, PRD §11.1 Detail booking; halaman `patient/appointments/show` (design/06 §3, design/03 §3/§5, design/04
 * §3/§4/§5.1/§7.2/§10, design/07 §3/§5, teks D-139). Props (whitelist, 404/403, boolean tombol) sudah dibuktikan
 * `Feature/Appointments/PatientAppointmentShowTest` dan tiap komponen oleh Vitest (`appointment-*.test.tsx`,
 * `patient-top-bar.test.tsx`); di sini hanya yang butuh browser: judul/h1/breadcrumb, isi di zona cabang, alert,
 * keadaan kosong, tautan dari Beranda, keyboard D-114, K1 390/768/1440 (08 §3 [D-111]). Tombol batal/ubah jadwal =
 * MT-T4.6-02 / MT-T4.7-02, blok antrean ter-poll = T5.5: tidak diuji di sini.
 */
const DETAIL_HEADER = '[data-test="appointment-detail-header"]';
const DETAIL_HISTORY = '[data-test="appointment-history"]';

/** Pemilik "Budi Pemilik" + anak "Dodi Pemilik"; satu cabang WIB, satu dokter. */
function detailFixture(string $doctorName = 'drg. Rina Wijaya', string $branchName = 'Cabang Utama'): array
{
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    test()->actingAs($owner);
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    $child = Patient::factory()->create(['account_user_id' => $owner->id, 'name' => 'Dodi Pemilik']);
    $branch = Branch::factory()->create(['name' => $branchName, 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create([
        'doctor_id' => Doctor::factory()->create(['display_name' => $doctorName])->id, 'branch_id' => $branch->id,
    ]);

    return [$owner, $self, $child, $practice];
}

/** Pendaftaran di sesi `$daysAhead` hari lagi (lokal cabang) pukul 08.00, empat jam. */
function detailBooking(DoctorBranch $practice, Patient $patient, AppointmentStatus $status, array $attributes = [], int $daysAhead = 2): Appointment
{
    $startsAt = CarbonImmutable::parse(CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->format('Y-m-d').' 08:00', 'Asia/Jakarta')->utc();
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
    ]);

    return Appointment::factory()->create([
        'created_by_user_id' => $patient->account_user_id, 'patient_id' => $patient->id,
        'appointment_session_id' => $session->id, 'status' => $status,
        'queue_number' => in_array($status, [AppointmentStatus::PendingApproval, AppointmentStatus::Rejected], true) ? null : 7,
        ...$attributes,
    ]);
}

/** Kejadian perubahan status pada waktu UTC tetap (tampil "9 Nov 2026, 10.15 WIB" untuk 03.15 UTC). */
function detailEvent(Appointment $appointment, AppointmentStatus $to, string $utc, ?string $reason = null): AppointmentEvent
{
    return AppointmentEvent::factory()->create([
        'appointment_id' => $appointment->id, 'to_status' => $to, 'reason' => $reason, 'occurred_at' => CarbonImmutable::parse($utc, 'UTC'),
    ]);
}

function detailPage(Appointment $appointment, int $width = 1440): mixed
{
    return visit("/appointments/{$appointment->id}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

/** "Selasa, 10 November 2026" untuk sesi `$daysAhead` hari lagi (design/07 §3). */
function detailDateText(int $daysAhead): string
{
    return CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->locale('id')->translatedFormat('l, j F Y');
}

it('BOOK-06, design/06 §3 [D-139]: judul, h1, breadcrumb, badge, nomor antrean, kartu info zona cabang, riwayat berurutan', function () {
    [, , $child, $practice] = detailFixture();
    $appointment = detailBooking($practice, $child, AppointmentStatus::Registered, ['reference_number' => 'BK-20261110-0042']);
    $first = detailEvent($appointment, AppointmentStatus::PendingApproval, '2026-11-09 03:15:00');
    $second = detailEvent($appointment, AppointmentStatus::Registered, '2026-11-09 05:30:00');

    $page = detailPage($appointment)
        ->assertTitleContains('Pendaftaran BK-20261110-0042')
        ->assertScript("document.querySelector('main h1').textContent", 'Pendaftaran BK-20261110-0042')
        ->assertSeeIn('nav[aria-label="breadcrumb"] a[href="/dashboard"]', 'Beranda')
        ->assertSeeIn('nav[aria-label="breadcrumb"] [aria-current="page"]', 'Pendaftaran BK-20261110-0042')
        ->assertSeeIn(DETAIL_HEADER.' [data-slot="badge"]', 'Terdaftar')
        ->assertSeeIn('@appointment-meta', 'Dodi Pemilik')
        ->assertSeeIn('@queue-number', 'Nomor antrean')
        ->assertSeeIn('@queue-number-value', '7')
        ->assertSeeIn('@appointment-info-value-patient', 'Dodi Pemilik')
        ->assertSeeIn('@appointment-info-value-doctor', 'drg. Rina Wijaya')
        ->assertSeeIn('@appointment-info-value-branch', 'Cabang Utama')
        ->assertSeeIn('@appointment-info-value-session', detailDateText(2))
        ->assertSeeIn('@appointment-info-value-session', '08.00–12.00 WIB')
        ->assertSeeIn(DETAIL_HISTORY.' h2', 'Riwayat status')
        ->assertSeeIn("@appointment-event-{$first->id}", 'Menunggu Persetujuan')
        ->assertSeeIn("@appointment-event-{$first->id}", '9 Nov 2026, 10.15 WIB')
        ->assertSeeIn("@appointment-event-{$second->id}", 'Terdaftar')
        ->assertSeeIn("@appointment-event-{$second->id}", '9 Nov 2026, 12.30 WIB');

    expect($page->script('() => [...document.querySelectorAll(\''.DETAIL_HISTORY.' li\')].map((li) => li.dataset.test)'))
        ->toBe(["appointment-event-{$first->id}", "appointment-event-{$second->id}"])
        ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1)
        // Alasan kosong → tak ada alert.
        ->and($page->script('() => document.querySelectorAll(\'main [data-slot="alert"]\').length'))->toBe(0);
});

it('BOOK-06, design/06 §3, design/04 §10 [D-139]: menunggu persetujuan → nomor antrean "—"; tanpa riwayat → kalimat kosong, bingkai tetap', function () {
    [, $self, , $practice] = detailFixture();
    $appointment = detailBooking($practice, $self, AppointmentStatus::PendingApproval);

    detailPage($appointment)
        ->assertSeeIn('@queue-number', 'Nomor antrean')
        ->assertSeeIn('@queue-number-value', '—')
        ->assertSeeIn(DETAIL_HEADER.' [data-slot="badge"]', 'Menunggu Persetujuan')
        ->assertSeeIn(DETAIL_HISTORY.' h2', 'Riwayat status')
        ->assertSeeIn(DETAIL_HISTORY, 'Belum ada riwayat status.')
        ->assertMissing(DETAIL_HISTORY.' ol');
});

it('BOOK-06, design/04 §4 [D-139]: alasan ditolak (danger), alasan dibatalkan (info), permintaan ubah jadwal menunggu (info) lengkap dengan teks', function () {
    [, $self, $child, $practice] = detailFixture();

    $rejected = detailBooking($practice, $self, AppointmentStatus::Rejected, ['rejection_reason' => 'Jadwal dokter berubah.']);
    $page = detailPage($rejected)
        ->assertSeeIn('@appointment-notice-rejected', 'Pendaftaran ditolak')
        ->assertSeeIn('@appointment-notice-rejected', 'Jadwal dokter berubah.')
        ->assertSeeIn('@queue-number-value', '—');
    expect($page->script('() => document.querySelector(\'[data-test="appointment-notice-rejected"]\').getAttribute("role")'))->toBe('alert');

    $cancelled = detailBooking($practice, $child, AppointmentStatus::Cancelled, ['cancellation_reason' => 'Sesi dibatalkan klinik.'], 3);
    $page = detailPage($cancelled)
        ->assertSeeIn('@appointment-notice-cancelled', 'Pendaftaran dibatalkan')
        ->assertSeeIn('@appointment-notice-cancelled', 'Sesi dibatalkan klinik.');
    expect($page->script('() => document.querySelector(\'[data-test="appointment-notice-cancelled"]\').getAttribute("role")'))->toBe('status');

    $original = detailBooking($practice, $self, AppointmentStatus::Registered, [], 4);
    detailBooking($practice, $self, AppointmentStatus::PendingApproval, ['rescheduled_from_appointment_id' => $original->id], 5);
    detailPage($original)
        ->assertSeeIn('@appointment-notice-pending-reschedule', 'Permintaan ubah jadwal menunggu persetujuan')
        ->assertSeeIn('@appointment-notice-pending-reschedule', 'Petugas akan menyetujui atau menolak permintaan Anda. Jadwal saat ini tetap berlaku sampai ada keputusan.');
});

it('D-114, D-139 butir 6/7: keyboard saja — Tab ke baris Beranda + cincin fokus + Enter membuka detail; di ponsel Tab ke "Kembali" + cincin + Enter kembali ke Beranda', function () {
    [, $self, , $practice] = detailFixture();
    $appointment = detailBooking($practice, $self, AppointmentStatus::Registered);
    $link = "upcoming-appointment-link-{$appointment->id}";

    $page = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('@upcoming-appointments', 'Budi Pemilik');
    for ($presses = 0; $presses < 60; $presses++) {
        $page->keys('html > body', ['Tab']);
        if ($page->script('() => document.activeElement.dataset.test') === $link) {
            break;
        }
    }
    $page->assertScript('() => document.activeElement.dataset.test', $link)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter']);
    $page->assertPathIs("/appointments/{$appointment->id}")
        ->assertScript("document.querySelector('main h1').textContent", 'Pendaftaran '.$appointment->reference_number);

    $page = detailPage($appointment, 390);
    for ($presses = 0; $presses < 20; $presses++) {
        $page->keys('html > body', ['Tab']);
        if ($page->script('() => document.activeElement.dataset.test') === 'patient-top-bar-back') {
            break;
        }
    }
    $page->assertScript('() => document.activeElement.dataset.test', 'patient-top-bar-back')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter']);
    $page->assertPathIs('/dashboard');
});

it('NFR-01, design/03 §3/§5, design/04 §3/§7.2 K1 [D-139]: 390/768/1440 — tanpa scroll horizontal, satu h1, tombol Kembali ponsel/tablet, bottom nav, kartu 1/2 kolom, angka antrean, baris riwayat', function () {
    [, $self, , $practice] = detailFixture('drg. Rina Wijaya, Sp.KG(K) Konservasi Gigi dan Endodonsi', 'Cabang Utama Jalan Merdeka Raya Nomor Seratus Dua Puluh Tiga');
    $self->update(['name' => 'Muhammad Abdurrahman Al-Fatih Prasetyo Wicaksono Nugraha Santoso']);
    $appointment = detailBooking($practice, $self, AppointmentStatus::Registered);
    detailEvent($appointment, AppointmentStatus::PendingApproval, '2026-11-09 03:15:00');
    detailEvent($appointment, AppointmentStatus::Registered, '2026-11-09 05:30:00', 'Disetujui petugas setelah pemeriksaan kuota sesi dan jadwal dokter pada hari yang sama.');
    detailEvent($appointment, AppointmentStatus::Cancelled, '2026-11-09 06:45:00', 'Pasien berhalangan hadir karena ada keperluan keluarga mendadak.');

    $measure = <<<'JS'
        () => {
            const box = (selector) => document.querySelector(selector).getBoundingClientRect();
            const cards = [...document.querySelectorAll('[data-test^="appointment-info-"]:not([data-test*="value"])')];
            const clipped = [...document.querySelectorAll('main [data-test]')].filter((el) => el.scrollWidth > el.clientWidth + 1).length;
            const back = document.querySelector('[data-test="patient-top-bar-back"]');
            const nav = document.querySelector('[data-test="patient-bottom-nav"]');
            const queue = box('[data-test="queue-number"]');
            const meta = box('[data-test="appointment-meta"]');
            const header = box('[data-test="appointment-detail-header"]');
            const badge = document.querySelector('[data-test="appointment-detail-header"] [data-slot="badge"]');
            const rows = [...document.querySelectorAll('[data-test="appointment-history"] li')];
            const value = getComputedStyle(document.querySelector('[data-test="queue-number-value"]'));

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                h1Visible: [...document.querySelectorAll('h1')].filter((h) => h.offsetParent !== null).length,
                backSize: back ? [Math.round(back.getBoundingClientRect().width), Math.round(back.getBoundingClientRect().height)] : null,
                navVisible: nav !== null && nav.getClientRects().length > 0, // fixed: offsetParent selalu null
                columns: new Set(cards.map((card) => Math.round(card.getBoundingClientRect().left))).size,
                cardCount: cards.length,
                sameRowSameHeight: cards.length < 4 || Math.round(cards[0].getBoundingClientRect().height) === Math.round(cards[1].getBoundingClientRect().height),
                queueBesideTitle: queue.top < meta.bottom && Math.abs(queue.right - header.right) < 2,
                queueBelowTitle: queue.top >= meta.bottom - 1,
                queueSize: [value.fontSize, value.fontWeight, value.fontVariantNumeric.includes('tabular-nums')],
                badgeHeight: Math.round(badge.getBoundingClientRect().height),
                badgeNowrap: getComputedStyle(badge).whiteSpace,
                rowHeights: rows.map((row) => Math.round(row.getBoundingClientRect().height)),
                clipped,
            };
        }
        JS;

    foreach ([390, 768, 1440] as $width) {
        $page = detailPage($appointment, $width);
        $m = $page->script($measure);
        $phone = $width < 1024;
        $wide = $width >= 768;

        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['h1Visible'])->toBe(1, "lebar {$width}: satu h1")
            ->and($m['navVisible'])->toBe($phone, "lebar {$width}: bottom nav")
            ->and($m['cardCount'])->toBe(4, "lebar {$width}: empat kartu")
            ->and($m['columns'])->toBe($wide ? 2 : 1, "lebar {$width}: kolom kartu")
            ->and($m['sameRowSameHeight'])->toBeTrue("lebar {$width}: kartu sebaris sama tinggi")
            ->and($m['queueSize'])->toBe(['24px', '700', true], "lebar {$width}: angka antrean 24px/700 tabular-nums")
            ->and($m['badgeHeight'])->toBe(24, "lebar {$width}: badge 24px")
            ->and($m['badgeNowrap'])->toBe('nowrap', "lebar {$width}: badge tidak membungkus")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: tidak ada teks terpotong");
        expect($m['backSize'])->toBe($phone ? [44, 44] : null, "lebar {$width}: tombol Kembali");
        expect($wide ? $m['queueBesideTitle'] : $m['queueBelowTitle'])->toBeTrue("lebar {$width}: posisi angka antrean");
        expect(min($m['rowHeights']))->toBeGreaterThanOrEqual(64, "lebar {$width}: baris riwayat ≥64px")
            ->and(count($m['rowHeights']))->toBe(3, "lebar {$width}: tiga baris riwayat");
    }
});
