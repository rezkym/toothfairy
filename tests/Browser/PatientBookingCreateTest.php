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
