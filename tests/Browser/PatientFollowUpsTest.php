<?php

use App\Enums\FollowUpStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * MED-07, PRD §11.1 Tindak lanjut; halaman `patient/follow-ups/index` (design/06 §3) dan kartu "Kontrol berikutnya" Beranda
 * (design/06 §3 butir 4) — MT-T6.8-02 bagian B, D-190: judul/h1 "Jadwal kontrol", baris seluruh keluarga dalam urutan server
 * (nama pasien selalu disebut, design/07 §6), badge, kosong, tombol utama "Daftar ke dokter", jalan masuk dari sidebar
 * desktop dan kartu Beranda (design/03 §2.1/§3), keyboard D-114, K1 390/768/1440. Kontrak HTTP (izin, whitelist, urutan,
 * `nextFollowUp`) sudah dibuktikan `tests/Feature/FollowUps/PatientFollowUpsTest.php`; isi baris per elemen di Vitest
 * `resources/js/components/follow-ups/*.test.tsx`: tidak diulang di sini (08 §3 [D-111]). Waktu nyata (tanpa travelTo).
 */
// D-289: wadah `patient-follow-ups` kini `<table>` (dulu daftar `<ul>`), baris `<tr>`.
const FOLLOW_UP_LIST = '[data-test="patient-follow-ups"]';
const FOLLOW_UP_REGISTER = '[data-test="patient-follow-ups-register"]';

/** Pemilik "Budi Pemilik" + anak "Dodi Pemilik"; satu kunjungan per pasien di Cabang Utama (WIB) dengan "drg. Rina Wijaya". */
function followUpsFixture(): array
{
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    test()->actingAs($owner);
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    $child = Patient::factory()->create(['account_user_id' => $owner->id, 'name' => 'Dodi Pemilik']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $visits = [];
    foreach ([$self, $child] as $patient) {
        $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
        $visits[$patient->id] = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => '2036-11-10 03:00:00']);
    }

    return [$owner, $self, $child, $visits];
}

function patientFollowUpOf(Visit $visit, ?int $daysAhead, ?string $note, FollowUpStatus $status = FollowUpStatus::Scheduled): FollowUp
{
    return FollowUp::factory()->create([
        'visit_id' => $visit->id, 'note' => $note, 'status' => $status,
        'due_on' => $daysAhead === null ? null : CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->toDateString(),
    ]);
}

function followUpLongDate(int $daysAhead): string
{
    return CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->locale('id')->translatedFormat('l, j F Y');
}

function followUpsPage(int $width = 1440): mixed
{
    return visit('/follow-ups')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('MED-07, design/06 §3, design/07 §6 [D-189, D-190 d], D-289: judul, h1, baris tabel seluruh keluarga urut server dengan nama pasien, tanggal, dokter, cabang, saran, badge; "Daftar ke dokter" ke pendaftaran', function () {
    [, $self, $child, $visits] = followUpsFixture();
    $later = patientFollowUpOf($visits[$self->id], 14, 'Kontrol tambalan gigi geraham kiri.');
    $sooner = patientFollowUpOf($visits[$child->id], 3, null);
    $closed = patientFollowUpOf($visits[$self->id], null, 'Kontrol karang gigi.', FollowUpStatus::Cancelled);

    $page = followUpsPage()
        ->assertTitleContains('Jadwal kontrol')
        ->assertScript("document.querySelector('main h1').textContent", 'Jadwal kontrol')
        ->assertSeeIn("@patient-follow-up-{$sooner->id}", 'Dodi Pemilik')
        ->assertSeeIn("@patient-follow-up-{$sooner->id}", 'Kontrol '.followUpLongDate(3))
        // D-289: dokter dan cabang kini dua sel (dulu satu baris "drg. Rina Wijaya · Cabang Utama").
        ->assertSeeIn("[data-test=\"patient-follow-up-{$sooner->id}\"] td:nth-child(3)", 'drg. Rina Wijaya')
        ->assertSeeIn("[data-test=\"patient-follow-up-{$sooner->id}\"] td:nth-child(4)", 'Cabang Utama')
        ->assertSeeIn("[data-test=\"patient-follow-up-{$sooner->id}\"] [data-slot=\"badge\"]", 'Terjadwal')
        ->assertSeeIn("@patient-follow-up-{$later->id}", 'Budi Pemilik')
        ->assertSeeIn("@patient-follow-up-{$later->id}", 'Kontrol tambalan gigi geraham kiri.')
        ->assertSeeIn("@patient-follow-up-{$closed->id}", 'Tanggal kontrol belum ditentukan')
        ->assertSeeIn("[data-test=\"patient-follow-up-{$closed->id}\"] [data-slot=\"badge\"]", 'Dibatalkan')
        ->assertSeeIn(FOLLOW_UP_REGISTER, 'Daftar ke dokter')
        ->assertAttribute(FOLLOW_UP_REGISTER, 'href', '/booking');

    expect($page->script('() => [...document.querySelectorAll(\''.FOLLOW_UP_LIST.' tbody tr\')].map((row) => row.dataset.test)'))
        ->toBe(["patient-follow-up-{$sooner->id}", "patient-follow-up-{$later->id}", "patient-follow-up-{$closed->id}"])
        ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1);

    $page->click(FOLLOW_UP_REGISTER)->assertPathIs('/booking');
});

it('design/04 §10, design/06 §3 [D-190 d], D-273, D-289: tanpa jadwal → "Belum ada jadwal kontrol." di satu baris tabel, tombol utama tetap', function () {
    followUpsFixture();

    followUpsPage()
        ->assertSeeIn(FOLLOW_UP_LIST, 'Belum ada jadwal kontrol.')
        ->assertScript('() => document.querySelectorAll(\''.FOLLOW_UP_LIST.' tbody tr\').length', 1)
        ->assertPresent(FOLLOW_UP_LIST.' tbody tr [data-slot="table-empty"]')
        ->assertSeeIn(FOLLOW_UP_REGISTER, 'Daftar ke dokter');
});

it('design/03 §2.1/§3, design/06 §3 butir 4 [D-189, D-190 a/c]: kartu "Kontrol berikutnya" di Beranda (ada/tidak ada) membuka halaman Kontrol; item sidebar desktop "Kontrol" aktif di halamannya; bottom nav lima tujuan termasuk Riwayat [D-192 a; harapan lama "tidak bertambah" diubah atas izin D-192]', function () {
    [, , $child, $visits] = followUpsFixture();

    // Tanpa jadwal: kartu tetap tampil dengan kalimat kosong + tautan.
    visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="next-follow-up"] h2', 'Kontrol berikutnya')
        ->assertSeeIn('@next-follow-up', 'Belum ada jadwal kontrol berikutnya.')
        ->assertSeeIn('@next-follow-up-link', 'Lihat jadwal kontrol');

    $next = patientFollowUpOf($visits[$child->id], 5, 'Kontrol tambalan.');
    $page = visit('/dashboard')->resize(390, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('@next-follow-up', 'Dodi Pemilik')
        ->assertSeeIn('@next-follow-up', 'Kontrol '.followUpLongDate(5))
        ->assertSeeIn('[data-test="next-follow-up"] [data-slot="badge"]', 'Terjadwal')
        ->assertDontSee('Belum ada jadwal kontrol berikutnya.');
    // Kartu sesudah "Pendaftaran mendatang" (design/06 §3 urutan butir 3 → 4).
    expect($page->script('() => !!(document.querySelector(\'[data-test="upcoming-appointments"]\').compareDocumentPosition(document.querySelector(\'[data-test="next-follow-up"]\')) & Node.DOCUMENT_POSITION_FOLLOWING)'))->toBeTrue()
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="patient-bottom-nav"] a\')].map((a) => a.textContent.trim())'))
        ->toBe(['Beranda', 'Daftar', 'Keluarga', 'Riwayat', 'Akun']);

    $page->click('@next-follow-up-link')->assertPathIs('/follow-ups')->assertSeeIn("@patient-follow-up-{$next->id}", 'Dodi Pemilik');

    followUpsPage()
        // D-262 [lama: selector [data-sidebar="menu-button"] — diubah atas izin D-254 c]: Kontrol anak Riwayat (menu-sub-button).
        ->assertAttribute('[data-sidebar="sidebar"] [data-active="true"][data-test^="nav-"]', 'data-test', 'nav-patient-follow-ups')
        ->assertSeeIn('[data-sidebar="sidebar"] [data-test="nav-patient-follow-ups"]', 'Kontrol');
});

it('08-testing §5A, design/07 §5, D-114 [D-190]: keyboard saja — Tab sampai "Daftar ke dokter" bercincin fokus, Enter membuka pendaftaran; Beranda: Tab ke "Lihat jadwal kontrol" + Enter', function () {
    followUpsFixture();

    $page = followUpsPage()->assertPresent(FOLLOW_UP_REGISTER);
    for ($presses = 0; $presses < 60; $presses++) {
        $page->keys('html > body', ['Tab']);
        if ($page->script('() => document.activeElement.dataset.test') === 'patient-follow-ups-register') {
            break;
        }
    }
    $page->assertScript('document.activeElement.dataset.test', 'patient-follow-ups-register')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys(FOLLOW_UP_REGISTER, ['Enter'])->assertPathIs('/booking');

    $home = visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@next-follow-up-link');
    for ($presses = 0; $presses < 80; $presses++) {
        $home->keys('html > body', ['Tab']);
        if ($home->script('() => document.activeElement.dataset.test') === 'next-follow-up-link') {
            break;
        }
    }
    $home->assertScript('document.activeElement.dataset.test', 'next-follow-up-link')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $home->keys('@next-follow-up-link', ['Enter'])->assertPathIs('/follow-ups');
});

it('NFR-01, design/03 §3/§6, design/04 §7.2 (K1) [D-190]: halaman Kontrol dan kartu Beranda rapi di 390/768/1440 tanpa scroll horizontal; tombol utama 44/40px, penuh lebar di ponsel; badge tidak terpotong', function () {
    [, $self, , $visits] = followUpsFixture();
    $followUp = patientFollowUpOf($visits[$self->id], 7, str_repeat('Kontrol tambalan gigi geraham kiri dan pembersihan karang gigi. ', 3));

    foreach (['/follow-ups' => FOLLOW_UP_REGISTER, '/dashboard' => '[data-test="next-follow-up-link"]'] as $path => $control) {
        $page = visit($path);
        foreach ([390, 768, 1440] as $width) {
            $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent($control);

            [$controlWidth, $controlHeight] = $page->script("() => { const r = document.querySelector('{$control}').getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; }");
            $badge = $path === '/follow-ups' ? "[data-test=\"patient-follow-up-{$followUp->id}\"] [data-slot=\"badge\"]" : '[data-test="next-follow-up"] [data-slot="badge"]';

            expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("{$path} lebar {$width}")
                ->and($controlHeight)->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "{$path} lebar {$width}")
                ->and($page->script("() => { const b = document.querySelector('{$badge}'); return b.scrollWidth <= b.clientWidth; }"))->toBeTrue("{$path} lebar {$width}");
            if ($path === '/follow-ups') {
                expect($width < 768 ? $controlWidth > $width - 80 : $controlWidth < 260)->toBeTrue("{$path} lebar {$width}");
            }
        }
    }
});
