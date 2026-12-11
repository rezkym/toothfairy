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
 * TC-01 (alur pilih dokter → sesi → konfirmasi), BOOK-06, BOOK-14, LIVE-04; sheet sukses `booking-summary-sheet`
 * domains/04-booking/ui.md §2.1 dan §3.4, design/04-components/05-overlays-feedback.md §2, design/06-accessibility.md §Fokus keyboard dan §Tabel, kontrol, dan pemilih tanggal; keputusan D-119. Tampilan halaman dan alasan nonaktif sudah dibuktikan
 * `PatientBookingCreateTest`, isi sheet per elemen `booking-summary-sheet.test.tsx` (Vitest), kontrak HTTP
 * `OnlineBookingHttpTest`: tidak diulang di sini (06-testing-pola-browser.md §Kapan Browser dipakai [D-111]). Durasi ≤ 4 menit (TC-01) diukur saat UAT.
 */
const FLOW_SHEET = '[role="dialog"]';

/** Akun Siti Aminah (self) + anak Dodi; dua dokter satu cabang. Anna (ID kecil) menjadi dokter default, Rina tujuan alur. */
function bookingFlowFixture(): array
{
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Siti Aminah']);
    test()->actingAs($owner);
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    $child = Patient::factory()->create([
        'account_user_id' => $owner->id, 'name' => 'Dodi Aminah', 'relationship_to_account' => FamilyRelationship::Child,
    ]);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $anna = DoctorBranch::factory()->create([
        'doctor_id' => Doctor::factory()->create(['display_name' => 'drg. Anna Putri'])->id, 'branch_id' => $branch->id,
    ]);
    $rina = DoctorBranch::factory()->create([
        'doctor_id' => Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya'])->id, 'branch_id' => $branch->id,
    ]);

    return [$self, $child, $anna, $rina];
}

function bookingFlowTomorrow(): string
{
    return CarbonImmutable::now('Asia/Jakarta')->addDay()->format('Y-m-d');
}

function bookingFlowSession(DoctorBranch $practice, string $localTime): AppointmentSession
{
    $startsAt = CarbonImmutable::parse(bookingFlowTomorrow().' '.$localTime, 'Asia/Jakarta')->utc();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
    ]);
}

function bookingFlowPage(): mixed
{
    return visit('/booking?date='.bookingFlowTomorrow())->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
}

/**
 * Tekan Tab dari awal halaman sampai elemen fokus memenuhi kondisi JS (maks. 60 kali); gagal bila tidak ketemu.
 * Hanya keyboard yang dipakai: tidak ada `focus()` programatik.
 */
function bookingFlowTabTo(mixed $page, string $condition): void
{
    for ($presses = 0; $presses < 60; $presses++) {
        $page->keys('html > body', ['Tab']);

        if ($page->script("() => !! (() => { const el = document.activeElement; return {$condition}; })()") === true) {
            return;
        }
    }

    throw new RuntimeException("Fokus tidak mencapai elemen dengan kondisi: {$condition}");
}

function bookingFlowSubmitDisabled(): string
{
    return "document.querySelector('[data-test=\"booking-submit\"]').disabled";
}

it('TC-01, BOOK-06/14, LIVE-04, 06-testing-pola-browser.md §Keyboard saja, domains/04-booking/ui.md §2.1, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal, D-114, D-119: alur keyboard saja — dokter → sesi → "Daftar" → sheet; fokus ke judul, terkurung, kembali ke "Daftar"', function () {
    [$self, , $anna, $rina] = bookingFlowFixture();
    bookingFlowSession($anna, '08:00');
    $session = bookingFlowSession($rina, '08:00');

    $page = bookingFlowPage();

    // 1. Pilih dokter: Tab sampai chip dokter, panah kanan memilih drg. Rina; sesi Rina menggantikan sesi Anna.
    bookingFlowTabTo($page, "el.getAttribute('role') === 'radio' && el.closest('[aria-label=\"Pilih dokter\"]') !== null");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['ArrowRight']);
    $page->assertScript("[...document.querySelectorAll('[aria-label=\"Pilih dokter\"] [role=\"radio\"]')].find((chip) => chip.textContent.includes('drg. Rina Wijaya')).getAttribute('aria-checked')", 'true')
        ->assertSeeIn("@session-card-{$session->id}", '5 dari 5');

    // 2. Pilih sesi: Tab sampai kartu sesi Rina, Spasi memilih.
    bookingFlowTabTo($page, "el.dataset.test === 'session-card-{$session->id}'");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Space']);
    $page->assertAttribute("@session-card-{$session->id}", 'aria-checked', 'true');

    // 3. Pasien tetap Siti (default); Tab ke pasien lalu "Daftar", Enter mengirim.
    bookingFlowTabTo($page, "el.id === 'patient'");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    bookingFlowTabTo($page, "el.dataset.test === 'booking-submit'");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter']);

    // 4. Sheet sukses: isi dari server, fokus di judul, tanpa toast, sisa kuota kartu mutakhir dari respons (LIVE-04).
    $page->assertSeeIn(FLOW_SHEET, 'Pendaftaran terkirim')
        ->assertScript('document.activeElement.dataset.test', 'booking-summary-title')
        ->assertMissing('[data-sonner-toast]')
        ->assertDontSeeIn(FLOW_SHEET, 'Lihat pendaftaran')
        ->assertSeeIn("@session-card-{$session->id}", '4 dari 5');

    $appointment = Appointment::query()->sole();
    expect($appointment->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($appointment->patient_id)->toBe($self->id)
        ->and($appointment->appointment_session_id)->toBe($session->id)
        ->and($appointment->queue_number)->toBeNull();
    $page->assertSeeIn(FLOW_SHEET, $appointment->reference_number)
        ->assertSeeIn(FLOW_SHEET, 'Siti Aminah')
        ->assertSeeIn(FLOW_SHEET, 'drg. Rina Wijaya')
        ->assertSeeIn(FLOW_SHEET.' [data-slot="badge"]', 'Menunggu Persetujuan');

    // 5. Fokus terkurung di sheet: Tab → "Daftar lagi" → "Tutup" → kembali ke "Daftar lagi", cincin fokus terlihat.
    $insideSheet = "document.activeElement.closest('[role=\"dialog\"]') !== null";
    $page->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Daftar lagi')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Tutup')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Tab'])
        ->assertScript($insideSheet, true)
        ->assertScript('document.activeElement.textContent', 'Daftar lagi');

    // 6. Enter pada "Daftar lagi": sheet tertutup, sesi terpilih dikosongkan, "Daftar" nonaktif → fokus ke alasan (D-119 butir 2/3).
    $page->keys('html > body', ['Enter'])
        ->assertMissing(FLOW_SHEET)
        ->assertScript('document.activeElement.dataset.test', 'booking-submit-reason')
        ->assertSeeIn('@booking-submit-reason', 'Pilih sesi dulu')
        ->assertScript(bookingFlowSubmitDisabled(), true)
        ->assertAttribute("@session-card-{$session->id}", 'aria-checked', 'false');

    // Alasan hanya target fokus program: bukan titik Tab (D-119 butir 3).
    expect($page->script("() => document.querySelector('[data-test=\"booking-submit-reason\"]').getAttribute('tabindex')"))->toBe('-1');
});

it('BOOK-06, domains/04-booking/ui.md §2.1, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal, D-119 butir 2/3: Esc menutup sheet — pasien dan filter dokter/tanggal tetap, sesi dikosongkan, fokus ke alasan', function () {
    [, $child, , $rina] = bookingFlowFixture();
    $session = bookingFlowSession($rina, '08:00');

    $page = visit('/booking?doctor_id='.$rina->doctor_id.'&date='.bookingFlowTomorrow())->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
    $page->click('#patient')->click('[role="option"]:has-text("Dodi Aminah")');
    $page->click("@session-card-{$session->id}")->click('@booking-submit');

    $page->assertSeeIn(FLOW_SHEET, 'Pendaftaran terkirim')
        ->assertSeeIn(FLOW_SHEET, 'Dodi Aminah')
        ->assertMissing('[data-sonner-toast]');
    expect(Appointment::query()->sole()->patient_id)->toBe($child->id);

    $page->keys('html > body', ['Escape'])
        ->assertMissing(FLOW_SHEET)
        ->assertScript('document.activeElement.dataset.test', 'booking-submit-reason')
        ->assertScript(bookingFlowSubmitDisabled(), true)
        ->assertAttribute("@session-card-{$session->id}", 'aria-checked', 'false')
        ->assertSeeIn('#patient', "Dodi Aminah (Anak) · {$child->medical_record_number}")
        ->assertSeeIn("@session-card-{$session->id}", 'Dodi Aminah sudah terdaftar di sesi ini');
    expect($page->script('() => new URL(location.href).searchParams.get("doctor_id")'))->toBe((string) $rina->doctor_id)
        ->and($page->script('() => new URL(location.href).searchParams.get("date")'))->toBe(bookingFlowTomorrow());
});
