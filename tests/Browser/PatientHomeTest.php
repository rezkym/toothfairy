<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * BOOK-06, BOOK-19, QUEUE-11; halaman `patient/dashboard` (Beranda) design/06 §3, design/03 §3/§3.1, design/04 §5/§7.1/§10,
 * teks D-137. Isi props (whitelist, urutan, status aktif, gerbang) sudah dibuktikan `Feature/Patients/PatientDashboardTest`
 * dan komponen oleh Vitest `upcoming-appointment-list.test.tsx`; di sini hanya yang butuh browser: judul/h1/sapaan,
 * isi baris di zona cabang, keadaan kosong, tombol utama, menu Beranda, keyboard D-114 (08 §3 [D-111]).
 * Ukuran 390/768/1440 (K1) ada di `ResponsiveLayoutTest`. Waktu nyata: browser tidak memakai travelTo.
 */
const HOME_LIST = '[data-test="upcoming-appointments"]';
const HOME_REGISTER = '[data-test="patient-home-register"]';

/** Pemilik "Budi Pemilik" + anak "Dodi Pemilik"; satu cabang WIB, satu dokter. */
function homeFixture(): array
{
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    test()->actingAs($owner);
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    $child = Patient::factory()->create(['account_user_id' => $owner->id, 'name' => 'Dodi Pemilik']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $practice = DoctorBranch::factory()->create([
        'doctor_id' => Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya'])->id, 'branch_id' => $branch->id,
    ]);

    return [$owner, $self, $child, $practice];
}

/** Pendaftaran pasien di sesi `$daysAhead` hari lagi (lokal cabang) pukul `$localTime`, empat jam. */
function homeBooking(DoctorBranch $practice, Patient $patient, AppointmentStatus $status, int $daysAhead, string $localTime): Appointment
{
    $startsAt = CarbonImmutable::parse(CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->format('Y-m-d').' '.$localTime, 'Asia/Jakarta')->utc();
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(4), 'capacity' => 5,
    ]);

    return Appointment::factory()->create([
        'created_by_user_id' => $patient->account_user_id, 'patient_id' => $patient->id,
        'appointment_session_id' => $session->id, 'status' => $status,
    ]);
}

/** "Selasa, 10 November 2026 · 08.00–12.00 WIB" (design/07 §3, D-118 butir 8). */
function homeSessionText(int $daysAhead, string $time): string
{
    $date = CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->locale('id');

    return $date->translatedFormat('l, j F Y').' · '.$time;
}

function homePage(int $width = 1440): mixed
{
    return visit('/dashboard')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('BOOK-06, BOOK-19, design/06 §3 [D-137]: judul, h1, sapaan, seksi, baris seluruh keluarga berurutan, tombol Daftar ke dokter', function () {
    [, $self, $child, $practice] = homeFixture();
    $later = homeBooking($practice, $self, AppointmentStatus::Registered, 3, '16:00');
    $sooner = homeBooking($practice, $child, AppointmentStatus::PendingApproval, 1, '08:00');

    $page = homePage()
        ->assertTitleContains('Beranda')
        ->assertScript("document.querySelector('main h1').textContent", 'Beranda')
        ->assertSeeIn('@patient-home-greeting', 'Halo, Budi Pemilik')
        ->assertSeeIn(HOME_LIST.' h2', 'Pendaftaran mendatang')
        ->assertSeeIn("@upcoming-appointment-{$sooner->id}", 'Dodi Pemilik')
        ->assertSeeIn("@upcoming-appointment-{$sooner->id}", 'drg. Rina Wijaya · Cabang Utama')
        ->assertSeeIn("@upcoming-appointment-{$sooner->id}", homeSessionText(1, '08.00–12.00 WIB'))
        ->assertSeeIn("[data-test=\"upcoming-appointment-{$sooner->id}\"] [data-slot=\"badge\"]", 'Menunggu Persetujuan')
        ->assertSeeIn("@upcoming-appointment-{$later->id}", 'Budi Pemilik')
        ->assertSeeIn("@upcoming-appointment-{$later->id}", homeSessionText(3, '16.00–20.00 WIB'))
        ->assertSeeIn("[data-test=\"upcoming-appointment-{$later->id}\"] [data-slot=\"badge\"]", 'Terdaftar')
        ->assertDontSee('Lihat semua')
        ->assertSeeIn(HOME_REGISTER, 'Daftar ke dokter')
        ->assertAttribute(HOME_REGISTER, 'href', '/booking');

    expect($page->script('() => [...document.querySelectorAll(\''.HOME_LIST.' li\')].map((li) => li.dataset.test)'))
        ->toBe(["upcoming-appointment-{$sooner->id}", "upcoming-appointment-{$later->id}"])
        // Satu h1 terlihat; sapaan bukan judul; tiap baris satu tautan ke detail pendaftaran (D-139 butir 6, MT-T4.9-02).
        ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1)
        ->and($page->script('() => document.querySelector(\'[data-test="patient-home-greeting"]\').tagName'))->not->toBe('H1')
        ->and($page->script('() => [...document.querySelectorAll(\''.HOME_LIST.' a\')].map((a) => new URL(a.href).pathname)'))
        ->toBe(["/appointments/{$sooner->id}", "/appointments/{$later->id}"]);

    $page->click(HOME_REGISTER)->assertPathIs('/booking');
});

it('BOOK-06, design/06 §3, design/04 §10 [D-137]: tanpa pendaftaran → kalimat kosong persis, bingkai tetap, tombol utama tetap', function () {
    homeFixture();

    $page = homePage()
        ->assertSeeIn(HOME_LIST.' h2', 'Pendaftaran mendatang')
        ->assertSeeIn(HOME_LIST, 'Belum ada pendaftaran. Daftar ke dokter untuk mendapatkan nomor antrean.')
        ->assertSeeIn('@patient-home-greeting', 'Halo, Budi Pemilik')
        ->assertSeeIn(HOME_REGISTER, 'Daftar ke dokter')
        ->assertMissing(HOME_LIST.' ul');

    expect($page->script('() => document.querySelectorAll(\'main [data-slot="alert"]\').length'))->toBe(0);
});

it('DL-49, D-47, D-137: Beranda di menu — bottom nav ponsel (paling kiri, aktif) dan sidebar desktop (aktif, tanpa item Dashboard ganda); dari Daftar kembali ke Beranda', function () {
    homeFixture();

    // Sidebar ≥1024px: Beranda di grup Pasien menggantikan "Dashboard" bagi pasien.
    homePage()
        ->assertAttribute('[data-sidebar="menu-button"][data-test="nav-patient-home"]', 'href', '/dashboard')
        ->assertAttribute('[data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-patient-home')
        ->assertMissing('[data-test="nav-dashboard"]');

    // Bottom nav <1024px: Beranda paling kiri dan aktif; dari /booking, mengetuk Beranda membuka Beranda.
    $page = visit('/booking')->resize(390, 900)->refresh()->assertNoJavaScriptErrors();
    expect($page->script('() => [...document.querySelectorAll(\'[data-test="patient-bottom-nav"] a\')].map((a) => a.textContent.trim())'))
        // Lima tujuan termasuk "Riwayat" (diubah atas izin D-192; lama: tanpa Riwayat).
        ->toBe(['Beranda', 'Daftar', 'Keluarga', 'Riwayat', 'Akun']);

    $page->click('[data-test="patient-bottom-nav"] a[href$="/dashboard"]')
        ->assertPathIs('/dashboard')
        ->assertAttribute('[data-test="patient-bottom-nav"] a[href$="/dashboard"]', 'aria-current', 'page')
        ->assertSeeIn(HOME_LIST.' h2', 'Pendaftaran mendatang');
});

it('D-114, BOOK-06: keyboard saja — Tab sampai "Daftar ke dokter" dengan cincin fokus, Enter membuka halaman booking', function () {
    homeFixture();

    $page = homePage()->assertSeeIn(HOME_REGISTER, 'Daftar ke dokter');

    for ($presses = 0; $presses < 60; $presses++) {
        $page->keys('html > body', ['Tab']);
        if ($page->script('() => document.activeElement.dataset.test') === 'patient-home-register') {
            break;
        }
    }

    $page->assertScript('() => document.activeElement.dataset.test', 'patient-home-register')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('html > body', ['Enter']);
    $page->assertPathIs('/booking');
});
