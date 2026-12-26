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

require_once __DIR__.'/ExpandableTextHelpers.php';

/**
 * MED-07, domains/06-clinical-records/ui.md §1 Tindak lanjut; halaman `patient/follow-ups/index` (domains/06-clinical-records/ui.md §2.7) dan kartu "Kontrol berikutnya" Beranda
 * (isi kartu domains/06-clinical-records/ui.md §2.7; letak di Beranda domains/04-booking/ui.md §2.2) — MT-T6.8-02 bagian B, D-190. Isi halaman (judul, h1, baris tabel seluruh keluarga, badge, kosong,
 * tombol "Daftar ke dokter", kartu Beranda) dibuktikan Vitest `pages/patient/follow-ups/index.test.tsx` dan
 * `pages/patient/dashboard.test.tsx`; menu sidebar/bottom nav oleh `app-sidebar*.test.tsx` dan `patient-bottom-nav.test.tsx`
 * [D-402]; kontrak HTTP oleh `tests/Feature/FollowUps/PatientFollowUpsTest.php`. Di sini hanya yang butuh browser: keyboard
 * D-114 dan K1 390/768/1440. Waktu nyata (tanpa travelTo).
 */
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

function followUpsPage(int $width = 1440): mixed
{
    return visit('/follow-ups')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, D-114 [D-190]: keyboard saja — Tab sampai "Daftar ke dokter" bercincin fokus, Enter membuka pendaftaran; Beranda: Tab ke "Lihat jadwal kontrol" + Enter', function () {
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

it('NFR-01, design/03-layout-navigation.md §3 dan §6, design/04-components/04-data-table.md §Pemakaian dan fitur (K1) [D-190]: halaman Kontrol dan kartu Beranda rapi di 390/768/1440 tanpa scroll horizontal; tombol utama 44/40px, penuh lebar di ponsel; badge tidak terpotong', function () {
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

/** Saran kontrol di batas dua baris (halaman pasien), per lebar layar. */
const OWN_FOLLOW_UP_BOUNDARY_NOTES = [
    768 => 'Gigi geraham bawah kiri sudah ditambal dengan',
    800 => 'Gigi geraham bawah kiri sudah ditambal dengan bahan',
    1024 => 'Gigi geraham bawah kiri sudah ditambal',
];

it('PK-64, design/04-components/03-tables-lists.md §Tampilkan selengkapnya, D-955: saran kontrol di halaman Kontrol pasien tidak bergoyang di 768/800/1024', function () {
    [, $self, , $visits] = followUpsFixture();
    $followUp = FollowUp::factory()->create([
        'visit_id' => $visits[$self->id]->id, 'due_on' => '2036-11-20', 'note' => OWN_FOLLOW_UP_BOUNDARY_NOTES[768],
    ]);
    $cell = "[data-test=\"patient-follow-up-{$followUp->id}\"] td:has(p.break-words)";

    $page = followUpsPage(768);

    foreach (OWN_FOLLOW_UP_BOUNDARY_NOTES as $width => $text) {
        $followUp->update(['note' => $text]);
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("{$cell} button[aria-controls]");

        expect(expandableTextPositions($page, $cell))->toHaveCount(1, "lebar {$width}: kolom Saran kontrol bergoyang");
        expect(expandableTextLines($page, "{$cell} p.break-words"))->toBe([3, 2], "lebar {$width}: teks bukan di batas dua baris");
    }
});
