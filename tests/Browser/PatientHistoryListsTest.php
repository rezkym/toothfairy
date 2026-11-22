<?php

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
 * D-255, jawaban orchestrator Q4–Q6; `patient/visits/index` dan `patient/follow-ups/index` (design/06 §3) — daftar baris
 * berpaginasi 20 per halaman, kolom cari `q` (anggota, dokter, cabang), `Berikutnya` membawa kata cari, kosong "tidak ditemukan",
 * tanpa scroll horizontal di 390/768/1440. Kontrak HTTP (urutan, cari, N+1) sudah dibuktikan
 * `tests/Feature/Patient/PatientHistoryListsTest.php`, komponen di Vitest `pages/patient/{visits,follow-ups}/index.test.tsx`: tidak diulang di sini.
 */

/** Pemilik "Budi Pemilik" dengan 21 kunjungan + 21 jadwal kontrol (cukup untuk dua halaman). */
function historyListsFixture(): void
{
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi Pemilik']);
    test()->actingAs($owner);
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Rina Wijaya']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    foreach (range(1, 21) as $number) {
        $startedAt = CarbonImmutable::parse('2036-10-01 03:00:00')->addDays($number);
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => $startedAt, 'ends_at' => $startedAt->addHour(),
        ]);
        $appointment = Appointment::factory()->create(['patient_id' => $self->id, 'appointment_session_id' => $session->id]);
        $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $startedAt]);
        FollowUp::factory()->create(['visit_id' => $visit->id, 'due_on' => $startedAt->addDays(30)->toDateString()]);
    }
}

it('D-255, design/04 §7.2: Riwayat kunjungan berpaginasi dan bisa dicari — rentang, Berikutnya membawa q, cari menyaring, tidak ditemukan, tanpa scroll horizontal', function (string $path, string $searchId, string $nav, string $notFound) {
    historyListsFixture();
    $page = visit($path);

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("nav[aria-label=\"{$nav}\"]", '1–20 dari 21');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }

    $page->click("nav[aria-label=\"{$nav}\"] a")
        ->assertSeeIn("nav[aria-label=\"{$nav}\"]", '21–21 dari 21');
    expect($page->script('() => new URL(location.href).searchParams.get("page")'))->toBe('2');

    $page->fill("#{$searchId}", 'Rina')->click('form[role=search] button[type=submit]')
        ->assertSeeIn("nav[aria-label=\"{$nav}\"]", '1–20 dari 21')
        ->assertValue("#{$searchId}", 'Rina');
    expect($page->script('() => new URL(location.href).searchParams.get("q")'))->toBe('Rina');

    $page->fill("#{$searchId}", 'Zulkarnain')->click('form[role=search] button[type=submit]')->assertSee($notFound);
})->with([
    'riwayat kunjungan' => ['/visits', 'visit-search', 'Halaman riwayat kunjungan', 'Riwayat kunjungan tidak ditemukan. Periksa ejaan kata kunci.'],
    'jadwal kontrol' => ['/follow-ups', 'follow-up-search', 'Halaman jadwal kontrol', 'Jadwal kontrol tidak ditemukan. Periksa ejaan kata kunci.'],
]);
