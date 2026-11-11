<?php

use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * BOOK-01, BOOK-11, BOOK-14, BOOK-19, D-15, DL-50; halaman `patient/booking/create` (design/06 §3) varian pasien
 * design/05 §1–§4, §7, §9; alert design/04 §4; teks dan keputusan D-118. Kontrak props/422 D-116/D-117 sudah
 * dibuktikan `tests/Feature/Appointments/OnlineBookingHttpTest.php`, tidak diulang di sini (08 §3 [D-111]).
 */
const BOOKING_DETAIL = '[data-test="booking-detail"]';

const BOOKING_PICKER = '[data-test="booking-picker"]';

/** Pemilik akun "Siti Aminah" (self) + anak "Dodi Aminah", sudah login; cabang WIB + dokter aktif. */
function bookingCreateFixture(): array
{
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Siti Aminah']);
    test()->actingAs($owner);
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    $child = Patient::factory()->create([
        'account_user_id' => $owner->id, 'name' => 'Dodi Aminah', 'relationship_to_account' => FamilyRelationship::Child,
    ]);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya']);
    $practice = DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);

    return [$owner, $self, $child, $practice];
}

/** Tanggal esok lokal cabang (jam nyata; browser tidak memakai travelTo). */
function bookingCreateTomorrow(): string
{
    return CarbonImmutable::now('Asia/Jakarta')->addDay()->format('Y-m-d');
}

/** @param array<string, mixed> $attributes */
function bookingCreateSession(DoctorBranch $practice, string $localTime, array $attributes = []): AppointmentSession
{
    $startsAt = CarbonImmutable::parse(bookingCreateTomorrow().' '.$localTime, 'Asia/Jakarta')->utc();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
        ...$attributes,
    ]);
}

/** "Selasa, 10 November 2026 · 08.00–12.00 WIB" [D-118 butir 8]. */
function bookingCreateSessionText(string $time): string
{
    $date = CarbonImmutable::parse(bookingCreateTomorrow(), 'Asia/Jakarta')->locale('id');

    return $date->translatedFormat('l, j F Y').' · '.$time;
}

function bookingCreatePage(int $width = 1440): mixed
{
    return visit('/booking?date='.bookingCreateTomorrow())->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function bookingCreateSubmitDisabled(): string
{
    return "document.querySelector('[data-test=\"booking-submit\"]').disabled";
}

it('design/06 §3, design/05 §2/§3.4, BOOK-01/14 [D-118 butir 1/2/7/8]: h1, dua panel, pasien default, ringkasan, checklist, "Daftar" nonaktif beralasan', function () {
    [, $self, , $practice] = bookingCreateFixture();
    $session = bookingCreateSession($practice, '08:00');

    $page = bookingCreatePage()
        ->assertTitleContains('Daftar ke dokter')
        ->assertScript("document.querySelector('main h1').textContent", 'Daftar ke dokter')
        ->assertSee('Pilih pasien, dokter, dan sesi. Pendaftaran dikirim ke petugas untuk disetujui.')
        ->assertSeeIn(BOOKING_PICKER.' h2', 'Pilih sesi')
        ->assertSeeIn(BOOKING_PICKER.' label[for="branch"]', 'Cabang')
        ->assertSeeIn(BOOKING_PICKER.' #branch', 'Cabang Utama')
        ->assertSeeIn(BOOKING_PICKER.' [role="radiogroup"][aria-label="Pilih dokter"]', 'drg. Rina Wijaya')
        ->assertPresent(BOOKING_PICKER.' [role="radiogroup"][aria-label="Pilih sesi"]')
        ->assertSeeIn("@session-card-{$session->id}", '08.00–12.00 WIB')
        ->assertSeeIn(BOOKING_DETAIL.' h2', 'Detail pendaftaran')
        ->assertSeeIn(BOOKING_DETAIL.' label[for="patient"]', 'Pasien')
        ->assertSeeIn(BOOKING_DETAIL.' #patient', "Siti Aminah (Diri sendiri) · {$self->medical_record_number}")
        ->assertSeeIn('@booking-summary', 'Dokter')
        ->assertSeeIn('@booking-summary', 'drg. Rina Wijaya')
        ->assertSeeIn('@booking-summary', 'Cabang Utama')
        ->assertSeeIn('@booking-summary-session', '—')
        ->assertSeeIn('@booking-checklist', 'Sebelum mendaftar')
        ->assertSeeIn('@booking-checklist', 'Pasien: Siti Aminah')
        ->assertSeeIn('@booking-checklist', 'Pendaftaran perlu disetujui petugas. Nomor antrean diberikan setelah disetujui')
        ->assertSeeIn('@booking-checklist', 'Pembatalan paling lambat 60 menit sebelum sesi dimulai')
        ->assertSeeIn('@booking-submit', 'Daftar')
        ->assertScript(bookingCreateSubmitDisabled(), true)
        ->assertSeeIn('@booking-submit-reason', 'Pilih sesi dulu')
        ->assertDontSee('Add to waitlist');

    // Alasan nonaktif terhubung ke tombol (design/07 §5): pembaca layar mendengar alasannya.
    expect($page->script("() => document.getElementById(document.querySelector('[data-test=\"booking-submit\"]').getAttribute('aria-describedby'))?.textContent"))
        ->toBe('Pilih sesi dulu');

    // Memilih sesi: ringkasan mengikuti panel kiri, alasan hilang, tombol aktif.
    $page->click("@session-card-{$session->id}")
        ->assertAttribute("@session-card-{$session->id}", 'aria-checked', 'true')
        ->assertSeeIn('@booking-summary-session', bookingCreateSessionText('08.00–12.00 WIB'))
        ->assertScript(bookingCreateSubmitDisabled(), false)
        ->assertMissing('@booking-submit-reason');
});

it('BOOK-19, design/05 §3.4: memilih anggota keluarga mengganti baris pasien di checklist', function () {
    [, , $child, $practice] = bookingCreateFixture();
    bookingCreateSession($practice, '08:00');

    $page = bookingCreatePage();
    $page->click('#patient')->click('[role="option"]:has-text("Dodi Aminah")');

    $page->assertSeeIn('#patient', "Dodi Aminah (Anak) · {$child->medical_record_number}")
        ->assertSeeIn('@booking-checklist', 'Pasien: Dodi Aminah')
        ->assertDontSeeIn('@booking-checklist', 'Siti Aminah');
});

it('BOOK-03, design/05 §3.3/§4 [D-118 butir 2/4]: pasien terpilih sudah terdaftar → kartu bertanda, alert danger, "Daftar" nonaktif', function () {
    [, , $child, $practice] = bookingCreateFixture();
    $session = bookingCreateSession($practice, '08:00');
    Appointment::factory()->create([
        'appointment_session_id' => $session->id, 'patient_id' => $child->id, 'status' => AppointmentStatus::PendingApproval,
    ]);

    $page = bookingCreatePage();
    $page->click("@session-card-{$session->id}")->assertScript(bookingCreateSubmitDisabled(), false);

    $page->click('#patient')->click('[role="option"]:has-text("Dodi Aminah")');

    $page->assertSeeIn("@session-card-{$session->id}", 'Dodi Aminah sudah terdaftar di sesi ini')
        ->assertSeeIn(BOOKING_DETAIL.' [role="alert"]', 'Dodi Aminah sudah terdaftar di sesi ini (Menunggu Persetujuan)')
        ->assertScript(bookingCreateSubmitDisabled(), true)
        ->assertSeeIn('@booking-submit-reason', 'Pilih sesi lain atau ganti pasien dulu');

    // Ganti pasien kembali → alert hilang, tombol aktif lagi.
    $page->click('#patient')->click('[role="option"]:has-text("Siti Aminah")');
    $page->assertMissing(BOOKING_DETAIL.' [role="alert"]')
        ->assertDontSeeIn("@session-card-{$session->id}", 'sudah terdaftar')
        ->assertScript(bookingCreateSubmitDisabled(), false);
});

it('design/05 §4, design/04 §4: kuota tinggal 1 → alert warning yang tidak memblokir', function () {
    [, , , $practice] = bookingCreateFixture();
    $session = bookingCreateSession($practice, '08:00', ['capacity' => 1]);

    bookingCreatePage()->click("@session-card-{$session->id}")
        ->assertSeeIn(BOOKING_DETAIL.' [role="status"]', 'Kuota tinggal 1. Segera kirim pendaftaran.')
        ->assertMissing(BOOKING_DETAIL.' [role="alert"]')
        ->assertScript(bookingCreateSubmitDisabled(), false);
});

it('BOOK-04, DL-35, design/05 §4 [D-118 butir 2/3]: 422 server tampil di tempat tanpa toast; pilih sesi lain menghapusnya', function () {
    [, , , $practice] = bookingCreateFixture();
    $session = bookingCreateSession($practice, '08:00', ['capacity' => 1]);
    $other = bookingCreateSession($practice, '16:00');

    $page = bookingCreatePage();
    $page->click("@session-card-{$session->id}")->assertScript(bookingCreateSubmitDisabled(), false);

    // Kuota habis saat pasien masih mengisi: server tetap memutuskan [DL-35].
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::PendingApproval]);
    $page->click('@booking-submit');

    $page->assertSeeIn(BOOKING_DETAIL.' [role="alert"]', 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.')
        ->assertScript(bookingCreateSubmitDisabled(), true)
        ->assertSeeIn('@booking-submit-reason', 'Pilih sesi lain atau ganti pasien dulu')
        ->assertMissing('[data-sonner-toast]');
    expect(Appointment::query()->count())->toBe(1);

    $page->click("@session-card-{$other->id}")
        ->assertMissing(BOOKING_DETAIL.' [role="alert"]')
        ->assertScript(bookingCreateSubmitDisabled(), false);
});

it('design/05 §4, design/04 §9.4 [D-118 butir 5]: gagal jaringan → toast error tetap, isian tidak hilang, tombol aktif lagi', function () {
    [, , $child, $practice] = bookingCreateFixture();
    $session = bookingCreateSession($practice, '08:00');

    $page = bookingCreatePage();
    $page->click('#patient')->click('[role="option"]:has-text("Dodi Aminah")');
    $page->click("@session-card-{$session->id}")->assertScript(bookingCreateSubmitDisabled(), false);

    // Putus jaringan hanya untuk kiriman POST berikutnya (XHR Inertia memicu event error).
    $page->script(<<<'JS'
        () => {
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, ...rest) {
                this.__method = method;
                return open.call(this, method, ...rest);
            };
            XMLHttpRequest.prototype.send = function (...args) {
                if (String(this.__method).toUpperCase() === 'POST') {
                    setTimeout(() => this.dispatchEvent(new ProgressEvent('error')), 0);
                    return;
                }
                return send.apply(this, args);
            };
        }
        JS);
    $page->click('@booking-submit');

    $page->assertSeeIn('[data-sonner-toast]', 'Gagal mengirim pendaftaran. Periksa koneksi lalu coba lagi.')
        ->assertSeeIn('#patient', "Dodi Aminah (Anak) · {$child->medical_record_number}")
        ->assertAttribute("@session-card-{$session->id}", 'aria-checked', 'true')
        ->assertScript(bookingCreateSubmitDisabled(), false);
    expect(Appointment::query()->count())->toBe(0);
});

it('08-testing §5A, design/05 §9, design/07 §5, D-114: alur keyboard — fokus terlihat, Spasi memilih sesi, Tab ke pasien lalu "Daftar"', function () {
    [, , , $practice] = bookingCreateFixture();
    $first = bookingCreateSession($practice, '08:00');
    $second = bookingCreateSession($practice, '16:00');

    $page = bookingCreatePage();

    $page->script("() => document.querySelector('[data-test=\"session-card-{$first->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("@session-card-{$first->id}", ['Space'])
        ->assertAttribute("@session-card-{$first->id}", 'aria-checked', 'true');

    // Desktop: urutan visual panel kiri lalu panel kanan (design/05 §2): sesi terakhir → pasien → "Daftar".
    $page->keys("@session-card-{$first->id}", ['Tab'])->assertScript('document.activeElement.dataset.test', "session-card-{$second->id}");
    $page->keys("@session-card-{$second->id}", ['Tab'])->assertScript('document.activeElement.id', 'patient');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('#patient', ['Tab'])->assertScript('document.activeElement.dataset.test', 'booking-submit');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §6, design/05 §2/§7: dua panel ≥1024px, satu kolom + tombol menempel di atas bottom nav <1024px, tanpa scroll horizontal', function () {
    [, , , $practice] = bookingCreateFixture();
    $session = bookingCreateSession($practice, '08:00');

    $page = visit('/booking?date='.bookingCreateTomorrow());

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click("@session-card-{$session->id}")
            ->assertSeeIn('@booking-submit', 'Daftar');

        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="booking-submit"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        $picker = $page->script("() => { const r = document.querySelector('".BOOKING_PICKER."').getBoundingClientRect(); return [Math.round(r.left), Math.round(r.right), Math.round(r.top)]; }");
        $detail = $page->script("() => { const r = document.querySelector('".BOOKING_DETAIL."').getBoundingClientRect(); return [Math.round(r.left), Math.round(r.width), Math.round(r.top)]; }");

        if ($width >= 1024) {
            // design/05 §2: kolom `1fr 380px` berjarak 16px, panel kanan menempel saat digulir.
            expect($detail[1])->toBe(380, "lebar {$width}")
                ->and($detail[0] - $picker[1])->toBe(16, "lebar {$width}")
                ->and($page->script("() => getComputedStyle(document.querySelector('".BOOKING_DETAIL."')).position"))->toBe('sticky', "lebar {$width}")
                ->and($page->script("() => document.querySelector('".BOOKING_DETAIL."').contains(document.querySelector('[data-test=\"booking-submit\"]'))"))->toBeTrue("lebar {$width}");
        } else {
            // design/05 §7: pasien paling atas, lalu sesi, lalu detail; tombol menempel tepat di atas bottom nav (56px)
            // dengan ringkasan pilihan 12px di atasnya.
            expect($page->script("() => document.getElementById('patient').getBoundingClientRect().top < document.querySelector('".BOOKING_PICKER."').getBoundingClientRect().top"))->toBeTrue("lebar {$width}")
                ->and($picker[2])->toBeLessThan($detail[2], "lebar {$width}")
                ->and($page->script("() => Math.round(document.querySelector('[data-test=\"booking-submit-bar\"]').getBoundingClientRect().bottom)"))
                ->toBe(900 - 56, "lebar {$width}")
                ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"booking-submit-bar\"]')).position"))->toBeIn(['sticky', 'fixed'], "lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"booking-selection-summary\"]').textContent"))->toBe(
                    CarbonImmutable::parse(bookingCreateTomorrow(), 'Asia/Jakarta')->locale('id')->isoFormat('ddd D MMM').' · 08.00–12.00 · drg. Rina Wijaya',
                    "lebar {$width}",
                )
                ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"booking-selection-summary\"]')).fontSize"))->toBe('12px', "lebar {$width}");
        }
    }
});

it('design/05 §2, D-118 butir 1 [D-137]: tombol Kembali di header ≥1024px menuju Beranda; di ponsel tidak ada (menu bawah memuat Beranda)', function () {
    bookingCreateFixture();

    $page = bookingCreatePage()
        ->assertSeeIn('@booking-back', 'Kembali')
        ->assertAttribute('@booking-back', 'href', '/dashboard');

    expect($page->script('() => Math.round(document.querySelector(\'[data-test="booking-back"]\').getBoundingClientRect().height)'))->toBeGreaterThanOrEqual(40)
        ->and($page->script('() => document.querySelector(\'[data-test="booking-back"]\').className'))->toContain('border-input');

    $page->click('@booking-back')->assertPathIs('/dashboard')
        ->assertSeeIn('[data-test="upcoming-appointments"] h2', 'Pendaftaran mendatang');

    bookingCreatePage(390)->assertMissing('@booking-back');
});

/*
 * Mode ubah jadwal (MT-T4.7-02): design/05 §6 (pasien terkunci, dokter/cabang terisi, kartu "Jadwal saat ini", alert info
 * jadwal lama tetap berlaku + "Aturan sementara" [DL-45, OQ-05 TERBUKA]), design/07 §2/§3, kontrak GET/POST D-131
 * (03-system-design §2.2), teks D-143. Props/422/Policy sudah dibuktikan `Feature/Appointments/RescheduleAppointmentTest`
 * (MT-T4.7-01); di sini hanya yang butuh browser.
 */
const RESCHEDULE_SHEET = '[role="dialog"]';

/** "Siti Aminah" (self) terdaftar di sesi esok 08.00; sesi tujuan esok 16.00. */
function bookingRescheduleFixture(array $target = []): array
{
    [$owner, $self, , $practice] = bookingCreateFixture();
    $old = bookingCreateSession($practice, '08:00');
    $appointment = Appointment::factory()->registered()->create([
        'created_by_user_id' => $owner->id, 'patient_id' => $self->id, 'appointment_session_id' => $old->id,
        'queue_number' => 3, 'sort_order' => 3,
    ]);

    return [$self, $appointment, $old, bookingCreateSession($practice, '16:00', $target)];
}

function bookingReschedulePage(Appointment $appointment, int $width = 1440): mixed
{
    return visit("/booking?reschedule_appointment_id={$appointment->id}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('design/05 §6, D-131, D-143 butir 2–6: mode ubah jadwal — judul, kartu "Jadwal saat ini", pasien terkunci, dokter/cabang terisi, alert info + "Aturan sementara", tombol "Ubah jadwal"', function () {
    [$self, $appointment, $old] = bookingRescheduleFixture();
    $deadlineDate = CarbonImmutable::parse(bookingCreateTomorrow(), 'Asia/Jakarta')->locale('id')->translatedFormat('l, j F Y');

    $page = bookingReschedulePage($appointment)
        ->assertTitleContains('Ubah jadwal')
        ->assertScript("document.querySelector('main h1').textContent", 'Ubah jadwal')
        ->assertSee('Pilih sesi baru untuk Siti Aminah. Permintaan dikirim ke petugas untuk disetujui.')
        ->assertSeeIn("nav[aria-label=\"breadcrumb\"] a[href=\"/appointments/{$appointment->id}\"]", "Pendaftaran {$appointment->reference_number}")
        ->assertSeeIn('nav[aria-label="breadcrumb"] [aria-current="page"]', 'Ubah jadwal')
        ->assertSeeIn('[data-test="reschedule-current"] h2', 'Jadwal saat ini')
        ->assertSeeIn('@reschedule-current', 'Siti Aminah')
        ->assertSeeIn('@reschedule-current', 'drg. Rina Wijaya')
        ->assertSeeIn('@reschedule-current', 'Cabang Utama')
        ->assertSeeIn('@reschedule-current', bookingCreateSessionText('08.00–12.00 WIB'))
        ->assertSeeIn('@reschedule-current', $appointment->reference_number)
        ->assertSeeIn('@booking-patient-locked', "Siti Aminah (Diri sendiri) · {$self->medical_record_number}")
        ->assertMissing('#patient')
        ->assertSeeIn(BOOKING_PICKER.' #branch', 'Cabang Utama')
        ->assertSeeIn(BOOKING_PICKER.' [role="radiogroup"][aria-label="Pilih dokter"] [aria-checked="true"]', 'drg. Rina Wijaya')
        ->assertSeeIn("@session-card-{$old->id}", 'Siti Aminah sudah terdaftar di sesi ini')
        ->assertSeeIn('@reschedule-notice', 'Jadwal lama tetap berlaku sampai jadwal baru disetujui petugas. Bila ditolak, jadwal lama tidak berubah.')
        ->assertSeeIn('@reschedule-notice', "Aturan sementara: ubah jadwal paling lambat 60 menit sebelum sesi lama dimulai, yaitu {$deadlineDate} · 07.00 WIB.")
        ->assertSeeIn('@booking-checklist', 'Pasien: Siti Aminah')
        ->assertSeeIn('@booking-submit', 'Ubah jadwal')
        ->assertScript(bookingCreateSubmitDisabled(), true)
        ->assertSeeIn('@booking-submit-reason', 'Pilih sesi dulu')
        ->assertAttribute('@booking-back', 'href', "/appointments/{$appointment->id}");

    expect($page->script('() => document.querySelector(\'[data-test="reschedule-notice"]\').getAttribute("role")'))->toBe('status');
});

it('BOOK-09, PRD Q61, design/05 §5/§6, D-143 butir 7: kirim → sheet "Permintaan ubah jadwal terkirim" tanpa toast; jadwal lama tetap; "Lihat pendaftaran" ke pendaftaran lama tanpa tombol Ubah jadwal', function () {
    [$self, $appointment, , $target] = bookingRescheduleFixture();

    $page = bookingReschedulePage($appointment)
        ->click("@session-card-{$target->id}")
        ->assertScript(bookingCreateSubmitDisabled(), false)
        ->click('@booking-submit')
        ->assertSeeIn(RESCHEDULE_SHEET, 'Permintaan ubah jadwal terkirim')
        ->assertScript('document.activeElement.dataset.test', 'booking-summary-title')
        ->assertSeeIn(RESCHEDULE_SHEET, 'Menunggu persetujuan petugas')
        ->assertMissing('@booking-summary-register-again')
        ->assertMissing('[data-sonner-toast]');

    $replacement = Appointment::query()->where('rescheduled_from_appointment_id', $appointment->id)->sole();
    expect($replacement->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($replacement->appointment_session_id)->toBe($target->id)
        ->and($replacement->patient_id)->toBe($self->id)
        ->and($appointment->fresh()->status)->toBe(AppointmentStatus::Registered);
    $page->assertSeeIn(RESCHEDULE_SHEET, $replacement->reference_number);

    $page->click('@booking-summary-view-appointment')
        ->assertPathIs("/appointments/{$appointment->id}")
        ->assertSeeIn('@appointment-notice-pending-reschedule', 'Permintaan ubah jadwal menunggu persetujuan')
        ->assertMissing('@reschedule-appointment-link');
});

it('DL-35, DL-45, design/05 §4, D-143 butir 6: 422 server (batas ubah jadwal lewat setelah halaman dimuat) tampil di tempat tanpa toast', function () {
    [, $appointment, $old, $target] = bookingRescheduleFixture();

    $page = bookingReschedulePage($appointment)->click("@session-card-{$target->id}");

    // Sesi lama dimajukan ke 30 menit lagi → batas sementara DL-45 lewat; server tetap memutuskan.
    $old->update(['starts_at' => CarbonImmutable::now('UTC')->addMinutes(30), 'ends_at' => CarbonImmutable::now('UTC')->addMinutes(270)]);
    $page->click('@booking-submit');

    $page->assertSeeIn(BOOKING_DETAIL.' [role="alert"]', 'Ubah jadwal mandiri paling lambat 60 menit sebelum sesi dimulai. Silakan hubungi klinik.')
        ->assertScript(bookingCreateSubmitDisabled(), true)
        ->assertMissing(RESCHEDULE_SHEET)
        ->assertMissing('[data-sonner-toast]');
    expect(Appointment::query()->where('rescheduled_from_appointment_id', $appointment->id)->exists())->toBeFalse();
});

it('08-testing §5A, design/05 §9, D-114: mode ubah jadwal — keyboard saja, Spasi memilih sesi, Tab ke "Ubah jadwal", Enter mengirim, fokus ke judul sheet', function () {
    [, $appointment, , $target] = bookingRescheduleFixture();

    $page = bookingReschedulePage($appointment);
    $page->script("() => document.querySelector('[data-test=\"session-card-{$target->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys("@session-card-{$target->id}", ['Space'])
        ->assertAttribute("@session-card-{$target->id}", 'aria-checked', 'true');

    // Pasien terkunci tidak bisa difokus: dari sesi terakhir langsung ke tombol "Ubah jadwal".
    $page->keys("@session-card-{$target->id}", ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'booking-submit')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@booking-submit', ['Enter'])
        ->assertSeeIn(RESCHEDULE_SHEET, 'Permintaan ubah jadwal terkirim')
        ->assertScript('document.activeElement.dataset.test', 'booking-summary-title');
    $page->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'booking-summary-view-appointment')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §6, design/05 §6/§7 K1: mode ubah jadwal 390/768/1440 — tanpa scroll horizontal, satu h1 (top bar "Ubah jadwal" <1024px), kartu jadwal saat ini paling atas, pasien terkunci di atas sesi, tombol menempel', function () {
    [, $appointment, , $target] = bookingRescheduleFixture();

    foreach ([390, 768, 1440] as $width) {
        $page = bookingReschedulePage($appointment, $width)->click("@session-card-{$target->id}");
        $m = $page->script(<<<'JS'
            () => {
                const box = (selector) => document.querySelector(selector).getBoundingClientRect();
                const topH1 = document.querySelector('[data-test="patient-top-bar"] h1');

                return {
                    overflow: document.documentElement.scrollWidth > window.innerWidth,
                    h1Visible: [...document.querySelectorAll('h1')].filter((h) => h.offsetParent !== null).length,
                    topTitle: topH1 && topH1.getClientRects().length > 0 ? topH1.textContent : null,
                    topBack: document.querySelector('[data-test="patient-top-bar-back"]')?.getAttribute('href') ?? null,
                    currentAbovePicker: box('[data-test="reschedule-current"]').top < box('[data-test="booking-picker"]').top,
                    lockedAbovePicker: box('[data-test="booking-patient-locked"]').top < box('[data-test="booking-picker"]').top,
                    clipped: [...document.querySelectorAll('main [data-test]')].filter((el) => el.scrollWidth > el.clientWidth + 1).length,
                    submitHeight: Math.round(box('[data-test="booking-submit"]').height),
                    barBottom: document.querySelector('[data-test="booking-submit-bar"]') ? Math.round(box('[data-test="booking-submit-bar"]').bottom) : null,
                };
            }
            JS);
        $phone = $width < 1024;

        expect($m['overflow'])->toBeFalse("lebar {$width}: tanpa scroll horizontal")
            ->and($m['h1Visible'])->toBe(1, "lebar {$width}: satu h1")
            ->and($m['topTitle'])->toBe($phone ? 'Ubah jadwal' : null, "lebar {$width}: judul top bar")
            ->and($m['topBack'])->toBe($phone ? "/appointments/{$appointment->id}" : null, "lebar {$width}: Kembali top bar")
            ->and($m['currentAbovePicker'])->toBeTrue("lebar {$width}: kartu jadwal saat ini di atas")
            ->and($m['clipped'])->toBe(0, "lebar {$width}: tidak ada teks terpotong")
            ->and($m['submitHeight'])->toBe($width < 768 ? 44 : 40, "lebar {$width}: tinggi tombol")
            ->and($m['barBottom'])->toBe($phone ? 900 - 56 : null, "lebar {$width}: tombol menempel di atas bottom nav");
        if ($phone) {
            expect($m['lockedAbovePicker'])->toBeTrue("lebar {$width}: pasien paling atas");
        }
    }
});
