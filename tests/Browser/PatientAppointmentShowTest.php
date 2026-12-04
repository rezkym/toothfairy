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
 * keadaan kosong, tautan dari Beranda, keyboard D-114, K1 390/768/1440 (08 §3 [D-111]). Tombol "Batalkan pendaftaran"/"Tarik
 * pendaftaran" + dialognya (BOOK-07/08, D-130, teks D-140; MT-T4.6-02) diuji di bagian bawah file ini. Tombol ubah
 * jadwal = MT-T4.7-02, blok antrean ter-poll = T5.5: tidak diuji di sini.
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

/**
 * Membuka halaman lalu menunggu huruf selesai dimuat sebelum test mengukur atau membaca tata letak [D-398 butir 2c]: orang
 * melihat halaman setelah selesai tampil, dan tinggi kartu bergantung pada huruf yang sedang terpakai (huruf cadangan sistem
 * lebih lebar dari Plus Jakarta Sans). `fonts.load` memaksa subset latin termuat (`fonts.ready` saja bisa langsung selesai
 * bila browser belum mulai memuat), lalu `fonts.ready` menunggu tata letak selesai. Bila huruf tetap tidak termuat
 * (mis. berkas 404), test berhenti dengan pesan jelas, bukan dengan ukuran kartu yang membingungkan.
 */
function detailPage(Appointment $appointment, int $width = 1440, int $height = 900): mixed
{
    $page = visit("/appointments/{$appointment->id}")->resize($width, $height)->refresh()->assertNoJavaScriptErrors();

    $fontLoaded = $page->script(<<<'JS'
        async () => {
            await document.fonts.load('400 16px "Plus Jakarta Sans Variable"');
            await document.fonts.ready;

            return document.fonts.check('400 16px "Plus Jakarta Sans Variable"');
        }
        JS);
    expect($fontLoaded)->toBeTrue('huruf Plus Jakarta Sans Variable tidak termuat; ukuran tata letak tidak bisa dipercaya');

    return $page;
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
        // Keputusan USER 11 Nov 2026 (b), D-144: judul breadcrumb terakhir (= judul top bar ponsel) cukup "Pendaftaran".
        ->assertScript("document.querySelector('nav[aria-label=\"breadcrumb\"] [aria-current=\"page\"]').textContent", 'Pendaftaran')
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

it('design/04 §3 "varian kartu data" [Keputusan USER 11 Nov 2026, D-144]: nilai kartu info berwarna teks utama (--foreground) 14px; label tetap 16px/600', function () {
    [, , $child, $practice] = detailFixture();
    $appointment = detailBooking($practice, $child, AppointmentStatus::Registered);

    $style = detailPage($appointment)->script(<<<'JS'
        () => {
            const probe = document.createElement('span');
            probe.className = 'text-foreground';
            document.body.append(probe);
            const foreground = getComputedStyle(probe).color;
            probe.remove();

            return ['patient', 'doctor', 'branch', 'session'].map((key) => {
                const value = getComputedStyle(document.querySelector(`[data-test="appointment-info-value-${key}"]`));
                const label = getComputedStyle(document.querySelector(`[data-test="appointment-info-${key}"] h3`));

                return [value.color === foreground, value.fontSize, label.fontSize, label.fontWeight];
            });
        }
        JS);

    expect($style)->toBe(array_fill(0, 4, [true, '14px', '16px', '600']));
});

it('design/03 §3, design/06 §3 [Keputusan USER 11 Nov 2026, D-144]: <1024px judul top bar "Pendaftaran" dan nomor BK lengkap tepat di bawahnya; ≥1024px h1 di badan halaman', function () {
    [, , $child, $practice] = detailFixture();
    $appointment = detailBooking($practice, $child, AppointmentStatus::Registered, ['reference_number' => 'BK-20261110-0042']);

    $measure = <<<'JS'
        () => {
            const topH1 = document.querySelector('[data-test="patient-top-bar"] h1');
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
        $m = detailPage($appointment, $width)->script($measure);

        expect($m)->toBe([
            'topTitle' => 'Pendaftaran', 'referenceVisible' => true, 'referenceText' => 'BK-20261110-0042',
            'referenceClipped' => false, 'referenceInsideScreen' => true, 'referenceFirst' => true, 'bodyH1Visible' => false,
        ], "lebar {$width}");
    }

    $m = detailPage($appointment, 1440)->script($measure);
    expect($m['topTitle'])->toBeNull()
        ->and($m['referenceVisible'])->toBeFalse()
        ->and($m['bodyH1Visible'])->toBeTrue();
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
            const items = [...document.querySelectorAll('[data-test^="appointment-info-"]:not([data-test*="value"])')];
            // Kartu yang terlihat = Card di dalam tiap <li> (design/04 §3 "Kartu info"); <li> selalu meregang oleh grid.
            const cards = items.map((item) => item.querySelector('[data-slot="card"]'));
            const rowsByTop = new Map();
            for (const card of cards) {
                const rect = card.getBoundingClientRect();
                const top = Math.round(rect.top);
                rowsByTop.set(top, [...(rowsByTop.get(top) ?? []), Math.round(rect.height)]);
            }
            const cardRows = [...rowsByTop.values()];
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
                columns: new Set(items.map((item) => Math.round(item.getBoundingClientRect().left))).size,
                cardCount: cards.length,
                cardRowSizes: cardRows.map((row) => row.length),
                sameRowSameHeight: cardRows.every((row) => new Set(row).size === 1),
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
            // design/04 §3 "Kartu info": kartu dalam satu baris sama tinggi. Di satu kolom (390) tiap kartu sendirian di barisnya,
            // jadi tidak ada perbandingan tinggi; di 768/1440 setiap baris berisi dua kartu dan semua baris diperiksa [D-398 butir 3].
            ->and($m['cardRowSizes'])->toBe($wide ? [2, 2] : [1, 1, 1, 1], "lebar {$width}: kartu per baris")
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

const CANCEL_TRIGGER = '[data-test="cancel-appointment-button"]';
const CANCEL_DIALOG = '[data-test="cancel-appointment-dialog"]';
const CANCEL_CUTOFF_TEXT = 'Batas pembatalan sudah lewat (60 menit sebelum sesi). Hubungi petugas.';

/** Pendaftaran pada sesi yang mulai di `$startsAt` (UTC), empat jam; untuk menguji batas cutoff. */
function cancelBookingAt(DoctorBranch $practice, Patient $patient, AppointmentStatus $status, CarbonImmutable $startsAt): Appointment
{
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
    ]);

    return Appointment::factory()->create([
        'created_by_user_id' => $patient->account_user_id, 'patient_id' => $patient->id,
        'appointment_session_id' => $session->id, 'status' => $status,
        'queue_number' => $status === AppointmentStatus::PendingApproval ? null : 7,
    ]);
}

it('BOOK-07, D-130, D-140, design/06 §3, design/04 §1/§8.1: Registered sebelum cutoff — tombol outline merah, dialog menyebut pasien, sukses → toast + status Dibatalkan + fokus ke wadah konten', function () {
    [, , $child, $practice] = detailFixture();
    $appointment = detailBooking($practice, $child, AppointmentStatus::Registered);

    $page = detailPage($appointment)
        ->assertSeeIn(CANCEL_TRIGGER, 'Batalkan pendaftaran')
        ->assertMissing('@appointment-cutoff-notice');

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

    $page->click(CANCEL_TRIGGER)
        ->assertPresent(CANCEL_DIALOG)
        ->assertSeeIn(CANCEL_DIALOG, 'Batalkan pendaftaran Dodi Pemilik?')
        ->assertSeeIn(CANCEL_DIALOG, 'Kuota sesi akan dibuka untuk pasien lain.')
        ->assertSeeIn('@cancel-appointment-back', 'Kembali')
        ->assertSeeIn('@cancel-appointment-confirm', 'Batalkan pendaftaran')
        ->assertScript('document.activeElement.dataset.test', 'cancel-appointment-back')
        ->assertMissing(CANCEL_DIALOG.' input')
        ->assertMissing(CANCEL_DIALOG.' textarea')
        ->click('@cancel-appointment-confirm')
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Dodi Pemilik dibatalkan.')
        ->assertMissing(CANCEL_DIALOG)
        ->assertMissing(CANCEL_TRIGGER)
        ->assertSeeIn(DETAIL_HEADER.' [data-slot="badge"]', 'Dibatalkan')
        // Pemicu hilang setelah status berubah → fokus ke wadah konten halaman, bukan jatuh ke body (D-140 butir 6).
        ->assertScript('document.activeElement.dataset.test', 'appointment-content');

    $fresh = $appointment->fresh();
    expect($fresh->status)->toBe(AppointmentStatus::Cancelled)
        ->and($fresh->cancellation_reason)->toBeNull();
});

it('BOOK-08, D-130, D-140: Menunggu Persetujuan — "Tarik pendaftaran", dialog dan toast menyebut nama pasien, status Dibatalkan', function () {
    [, $self, , $practice] = detailFixture();
    $appointment = detailBooking($practice, $self, AppointmentStatus::PendingApproval);

    detailPage($appointment)
        ->assertSeeIn(CANCEL_TRIGGER, 'Tarik pendaftaran')
        ->click(CANCEL_TRIGGER)
        ->assertSeeIn(CANCEL_DIALOG, 'Tarik pendaftaran Budi Pemilik?')
        ->assertSeeIn(CANCEL_DIALOG, 'Permintaan pendaftaran ini tidak akan diproses petugas.')
        ->assertSeeIn('@cancel-appointment-confirm', 'Tarik pendaftaran')
        ->click('@cancel-appointment-confirm')
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Budi Pemilik ditarik.')
        ->assertMissing(CANCEL_TRIGGER)
        ->assertSeeIn(DETAIL_HEADER.' [data-slot="badge"]', 'Dibatalkan');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('BOOK-07, design/06 §3 [D-138, D-140]: lewat cutoff — tombol tidak tampil, diganti teks persis; status lain tanpa tombol dan tanpa teks', function () {
    [, $self, , $practice] = detailFixture();
    $late = cancelBookingAt($practice, $self, AppointmentStatus::Registered, CarbonImmutable::now('UTC')->addMinutes(30));

    $page = detailPage($late, 390)
        ->assertSeeIn('@appointment-cutoff-notice', CANCEL_CUTOFF_TEXT)
        ->assertMissing(CANCEL_TRIGGER);
    expect($page->script('() => document.querySelectorAll(\'[data-test="appointment-actions"] button\').length'))->toBe(0)
        ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse();

    // Satu sesi per hari (unik dokter + waktu mulai): hari berbeda per status.
    foreach ([AppointmentStatus::Completed, AppointmentStatus::Waiting, AppointmentStatus::Rejected] as $day => $status) {
        $other = detailBooking($practice, $self, $status, [], 3 + $day);

        detailPage($other)
            ->assertMissing(CANCEL_TRIGGER)
            ->assertMissing('@appointment-cutoff-notice')
            ->assertMissing('@appointment-actions');
    }
});

it('BOOK-07, D-130, design/04 §9.4 [D-140 butir 5]: galat 422 tampil sebagai alert di dalam dialog (tanpa toast), dialog tetap terbuka; setelah ditutup halaman memuat ulang keadaan terbaru dan fokus ke wadah konten', function () {
    [, , $child, $practice] = detailFixture();
    $appointment = detailBooking($practice, $child, AppointmentStatus::Registered);

    $page = detailPage($appointment)
        ->click(CANCEL_TRIGGER)
        ->assertPresent(CANCEL_DIALOG);

    // Sesi dimajukan ke 30 menit lagi setelah halaman dimuat → saat dikirim, server menolak (lewat cutoff).
    AppointmentSession::query()->whereKey($appointment->appointment_session_id)->update([
        'starts_at' => CarbonImmutable::now('UTC')->addMinutes(30), 'ends_at' => CarbonImmutable::now('UTC')->addMinutes(270),
    ]);

    $page->click('@cancel-appointment-confirm')
        ->assertSeeIn('@cancel-error', 'Pembatalan mandiri paling lambat 60 menit sebelum sesi dimulai. Silakan hubungi klinik.')
        ->assertPresent(CANCEL_DIALOG)
        ->assertMissing('[data-sonner-toast]');
    expect($page->script('() => document.querySelector(\'[data-test="cancel-error"]\').getAttribute("role")'))->toBe('alert');
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered);

    $page->click('@cancel-appointment-back')
        ->assertMissing(CANCEL_DIALOG)
        ->assertSeeIn('@appointment-cutoff-notice', CANCEL_CUTOFF_TEXT)
        ->assertMissing(CANCEL_TRIGGER)
        ->assertScript('document.activeElement.dataset.test', 'appointment-content');
});

it('D-114, design/04 §8.1, design/07 §5: keyboard — pemicu fokus + cincin, Enter membuka dialog, fokus awal "Kembali" dan terkurung, Esc menutup dan fokus kembali ke pemicu tanpa mengubah data', function () {
    [, , $child, $practice] = detailFixture();
    $appointment = detailBooking($practice, $child, AppointmentStatus::Registered);

    $page = detailPage($appointment);
    $page->script('() => document.querySelector(\'[data-test="cancel-appointment-button"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys(CANCEL_TRIGGER, ['Enter'])
        ->assertPresent(CANCEL_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'cancel-appointment-back')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    for ($presses = 0; $presses < 6; $presses++) {
        $page->keys(CANCEL_DIALOG, ['Tab']);
        $page->assertScript('document.querySelector(\'[data-test="cancel-appointment-dialog"]\').contains(document.activeElement)', true);
    }

    $page->script('() => document.querySelector(\'[data-test="cancel-appointment-confirm"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->script('() => document.querySelector(\'[data-test="cancel-appointment-back"]\').focus()');
    $page
        // Escape yang ditekan saat dialog masih beranimasi tidak menutupnya (D-111 b): tunggu animasi selesai.
        ->assertScript('document.querySelector(\'[data-test="cancel-appointment-dialog"]\').getAnimations().length === 0', true)
        ->keys(CANCEL_DIALOG, ['Escape'])
        ->assertMissing(CANCEL_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'cancel-appointment-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered);
});

it('NFR-01, design/06 §3, design/04 §1/§8.1 K1 [D-140]: 390/768/1440 — tombol 44/40px, bar menempel di atas bottom nav hanya <768px, dialog muat tanpa scroll horizontal, nama panjang, tombol dialog 44/40px', function () {
    [, $self, , $practice] = detailFixture('drg. Rina Wijaya, Sp.KG(K) Konservasi Gigi dan Endodonsi', 'Cabang Utama Jalan Merdeka Raya Nomor Seratus Dua Puluh Tiga');
    $self->update(['name' => 'Muhammad Abdurrahman Al-Fatih Prasetyo Wicaksono Nugraha Santoso']);
    $appointment = detailBooking($practice, $self, AppointmentStatus::Registered);
    detailEvent($appointment, AppointmentStatus::PendingApproval, '2026-11-09 03:15:00');
    detailEvent($appointment, AppointmentStatus::Registered, '2026-11-09 05:30:00', 'Disetujui petugas setelah pemeriksaan kuota sesi dan jadwal dokter pada hari yang sama.');

    // Toleransi 1px pada `barAboveNav`: bottom nav punya garis atas 1px (design/03 §3) yang menimpa tepi bar.
    $measure = <<<'JS'
        () => {
            const rect = (selector) => document.querySelector(selector).getBoundingClientRect();
            const trigger = rect('[data-test="cancel-appointment-button"]');
            const bar = document.querySelector('[data-test="appointment-actions"]');
            const barRect = bar.getBoundingClientRect();
            const sheetRect = document.querySelector('[data-test="content-sheet"]').getBoundingClientRect();
            const nav = document.querySelector('[data-test="patient-bottom-nav"]');
            const dialog = document.querySelector('[data-test="cancel-appointment-dialog"]');
            const dialogRect = dialog ? dialog.getBoundingClientRect() : null;
            const back = dialog ? rect('[data-test="cancel-appointment-back"]') : null;
            const confirm = dialog ? rect('[data-test="cancel-appointment-confirm"]') : null;
            const separate = back === null ? null : back.right <= confirm.left + 1 || confirm.right <= back.left + 1 || back.bottom <= confirm.top + 1 || confirm.bottom <= back.top + 1;
            const clipped = dialog ? [...dialog.querySelectorAll('h2, p, button')].filter((el) => el.scrollWidth > el.clientWidth + 1).length : null;

            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                triggerHeight: Math.round(trigger.height),
                triggerWidth: Math.round(trigger.width),
                barPosition: getComputedStyle(bar).position,
                barFlushWithSheet: Math.round(barRect.left) === Math.round(sheetRect.left) && Math.round(barRect.right) === Math.round(sheetRect.right),
                barAboveNav: nav !== null && nav.getClientRects().length > 0 ? Math.abs(barRect.bottom - nav.getBoundingClientRect().top) <= 1 : null,
                triggerFillsBar: Math.round(trigger.width) >= Math.round(barRect.width) - 33,
                dialogInside: dialogRect === null ? null : dialogRect.left >= 0 && dialogRect.right <= window.innerWidth && dialogRect.top >= 0 && dialogRect.bottom <= window.innerHeight,
                dialogWidth: dialogRect === null ? null : Math.round(dialogRect.width),
                buttonHeights: back === null ? null : [Math.round(back.height), Math.round(confirm.height)],
                buttonsSeparate: separate,
                clipped,
            };
        }
        JS;

    foreach ([390, 768, 1440] as $width) {
        $phone = $width < 768;
        $page = detailPage($appointment, $width, 560);
        $m = $page->script($measure);

        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['triggerHeight'])->toBe($phone ? 44 : 40, "lebar {$width}: tinggi tombol")
            ->and($m['barPosition'])->toBe($phone ? 'sticky' : 'static', "lebar {$width}: bar menempel hanya di ponsel")
            ->and($m['barFlushWithSheet'])->toBe($phone, "lebar {$width}: bar selebar lembar inset hanya di ponsel")
            ->and($m['triggerFillsBar'])->toBe($phone, "lebar {$width}: tombol penuh lebar hanya di ponsel");
        if ($phone) {
            expect($m['barAboveNav'])->toBeTrue("lebar {$width}: bar menempel tepat di atas bottom nav");
        } else {
            expect($m['triggerWidth'])->toBeLessThan(320, "lebar {$width}: tombol selebar isinya");
        }

        $page->click(CANCEL_TRIGGER)->assertPresent(CANCEL_DIALOG)
            ->assertScript('document.querySelector(\'[data-test="cancel-appointment-dialog"]\').getAnimations().length === 0', true)
            ->assertSeeIn(CANCEL_DIALOG, 'Batalkan pendaftaran Muhammad Abdurrahman Al-Fatih Prasetyo Wicaksono Nugraha Santoso?');
        $m = $page->script($measure);

        expect($m['overflow'])->toBeFalse("lebar {$width}: dialog tanpa scroll horizontal")
            ->and($m['dialogInside'])->toBeTrue("lebar {$width}: dialog di dalam layar")
            ->and($m['dialogWidth'])->toBeLessThanOrEqual(480, "lebar {$width}: dialog maks 480px")
            ->and($m['buttonHeights'])->toBe($phone ? [44, 44] : [40, 40], "lebar {$width}: tinggi tombol dialog")
            ->and($m['buttonsSeparate'])->toBeTrue("lebar {$width}: tombol dialog tidak bertumpuk")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: tidak ada teks dialog terpotong");
    }
});

/*
 * Tombol "Ubah jadwal" (MT-T4.7-02): design/06 §3 (aksi utama, registered sebelum cutoff; aksi lain sekunder), design/05
 * §6 (pintu masuk), 03-system-design §2.2 D-138 (`can_reschedule`, `has_pending_reschedule`), D-143 butir 1.
 */
const RESCHEDULE_LINK = '[data-test="reschedule-appointment-link"]';

it('BOOK-09, design/06 §3, D-138, D-143 butir 1: Terdaftar sebelum cutoff → tombol utama "Ubah jadwal" menuju booking mode ubah jadwal; menunggu ubah jadwal, lewat cutoff, dan status lain → tidak tampil', function () {
    [, $self, , $practice] = detailFixture();
    $appointment = detailBooking($practice, $self, AppointmentStatus::Registered);

    $page = detailPage($appointment)
        ->assertSeeIn(RESCHEDULE_LINK, 'Ubah jadwal')
        ->assertAttribute(RESCHEDULE_LINK, 'href', "/booking?reschedule_appointment_id={$appointment->id}");
    $style = $page->script(<<<'JS'
        () => {
            const probe = document.createElement('span');
            probe.className = 'bg-primary';
            document.body.append(probe);
            const expected = getComputedStyle(probe).backgroundColor;
            probe.remove();

            return getComputedStyle(document.querySelector('[data-test="reschedule-appointment-link"]')).backgroundColor === expected;
        }
        JS);
    expect($style)->toBeTrue();

    $page->click(RESCHEDULE_LINK)
        ->assertPathIs('/booking')
        ->assertScript("document.querySelector('main h1').textContent", 'Ubah jadwal');

    $original = detailBooking($practice, $self, AppointmentStatus::Registered, [], 4);
    detailBooking($practice, $self, AppointmentStatus::PendingApproval, ['rescheduled_from_appointment_id' => $original->id], 5);
    detailPage($original)->assertPresent('@appointment-notice-pending-reschedule')
        ->assertMissing(RESCHEDULE_LINK)
        ->assertPresent(CANCEL_TRIGGER);

    $late = cancelBookingAt($practice, $self, AppointmentStatus::Registered, CarbonImmutable::now('UTC')->addMinutes(30));
    detailPage($late)->assertMissing(RESCHEDULE_LINK);

    foreach ([AppointmentStatus::PendingApproval, AppointmentStatus::Completed] as $day => $status) {
        detailPage(detailBooking($practice, $self, $status, [], 7 + $day))->assertMissing(RESCHEDULE_LINK);
    }
});

it('D-114, design/07 §5: keyboard — "Ubah jadwal" fokus + cincin, Tab berikutnya ke tombol batal, Enter membuka halaman ubah jadwal', function () {
    [, $self, , $practice] = detailFixture();
    $appointment = detailBooking($practice, $self, AppointmentStatus::Registered);

    $page = detailPage($appointment);
    $page->script('() => document.querySelector(\'[data-test="reschedule-appointment-link"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(RESCHEDULE_LINK, ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'cancel-appointment-button');
    $page->script('() => document.querySelector(\'[data-test="reschedule-appointment-link"]\').focus()');
    $page->keys(RESCHEDULE_LINK, ['Enter'])
        ->assertPathIs('/booking')
        ->assertSeeIn('@reschedule-current', $appointment->reference_number);
});

it('NFR-01, design/06 §3 K1, D-143 butir 1: 390/768/1440 — ponsel dua tombol bertumpuk penuh lebar di bar menempel; ≥768px satu baris selebar isinya; tinggi 44/40px', function () {
    [, $self, , $practice] = detailFixture();
    $appointment = detailBooking($practice, $self, AppointmentStatus::Registered);

    foreach ([390, 768, 1440] as $width) {
        $phone = $width < 768;
        $m = detailPage($appointment, $width, 560)->script(<<<'JS'
            () => {
                const link = document.querySelector('[data-test="reschedule-appointment-link"]').getBoundingClientRect();
                const cancel = document.querySelector('[data-test="cancel-appointment-button"]').getBoundingClientRect();
                const bar = document.querySelector('[data-test="appointment-actions"]');

                return {
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                    heights: [Math.round(link.height), Math.round(cancel.height)],
                    stacked: link.bottom <= cancel.top + 1,
                    sameRow: Math.abs(link.top - cancel.top) < 1 && link.right <= cancel.left,
                    linkFillsBar: Math.round(link.width) >= Math.round(bar.getBoundingClientRect().width) - 33,
                    linkWidth: Math.round(link.width),
                    barPosition: getComputedStyle(bar).position,
                };
            }
            JS);

        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['heights'])->toBe($phone ? [44, 44] : [40, 40], "lebar {$width}: tinggi tombol")
            ->and($m['barPosition'])->toBe($phone ? 'sticky' : 'static', "lebar {$width}: bar menempel hanya di ponsel");
        if ($phone) {
            expect($m['stacked'])->toBeTrue("lebar {$width}: bertumpuk")
                ->and($m['linkFillsBar'])->toBeTrue("lebar {$width}: penuh lebar");
        } else {
            expect($m['sameRow'])->toBeTrue("lebar {$width}: satu baris, Ubah jadwal lebih dulu")
                ->and($m['linkWidth'])->toBeLessThan(320, "lebar {$width}: selebar isinya");
        }
    }
});
