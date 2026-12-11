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
 * D-255, jawaban orchestrator Q4–Q6; `patient/visits/index` dan `patient/follow-ups/index` (domains/06-clinical-records/ui.md §2.7) — tabel
 * berpaginasi 10 per halaman (D-286, D-289), kolom cari `q` otomatis (anggota, dokter, cabang; D-287), kosong "tidak ditemukan",
 * tanpa scroll horizontal di 390/768/1440. Kontrak HTTP (urutan, cari, N+1) sudah dibuktikan
 * `tests/Feature/Patient/PatientHistoryListsTest.php`, komponen di Vitest `pages/patient/{visits,follow-ups}/index.test.tsx`: tidak diulang di sini.
 */

/** Pemilik "Budi Pemilik" dengan 21 kunjungan + 21 jadwal kontrol (tiga halaman dengan bawaan 10, D-286). */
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

it('D-255, design/04-components/03-tables-lists.md §Daftar baris dan ringkasan, D-286, D-287, D-291, D-294: Riwayat kunjungan berpaginasi dan bisa dicari — rentang di baris bawah, tombol paginasi, cari otomatis menyaring, tidak ditemukan, tanpa scroll horizontal', function (string $path, string $searchId, string $nav, string $info, string $notFound) {
    historyListsFixture();
    $page = visit($path);
    // D-291: rentang "1–10 dari N" di baris bawah `{tabel}-pagination` di baris bawah tabel, bukan di nav paginasi.
    $range = "[data-test=\"{$info}\"] [data-slot=\"pagination-range\"]";

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn($range, '1–10 dari 21')
            ->assertPresent("nav[aria-label=\"{$nav}\"]");

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }

    // D-286: 21 baris dengan bawaan 10 per halaman = tiga halaman.
    $page->click("nav[aria-label=\"{$nav}\"] button[aria-label=\"Ke halaman berikutnya\"]")
        ->assertSeeIn($range, '11–20 dari 21');
    expect($page->script('() => new URL(location.href).searchParams.get("page")'))->toBe('2');
    $page->click("nav[aria-label=\"{$nav}\"] button[aria-label=\"Ke halaman terakhir\"]")
        ->assertSeeIn($range, '21–21 dari 21');
    expect($page->script('() => new URL(location.href).searchParams.get("page")'))->toBe('3');

    // D-287: tanpa tombol "Cari"; kata cari (≥2 huruf) terkirim otomatis dan halaman kembali ke 1.
    $page->fill("#{$searchId}", 'Rina')
        ->assertQueryStringHas('q', 'Rina')
        ->assertSeeIn($range, '1–10 dari 21')
        ->assertValue("#{$searchId}", 'Rina');
    expect($page->script('() => new URL(location.href).searchParams.has("page")'))->toBeFalse();

    $page->fill("#{$searchId}", 'Zulkarnain')->assertQueryStringHas('q', 'Zulkarnain')->assertSee($notFound);
})->with([
    'riwayat kunjungan' => ['/visits', 'visit-search', 'Halaman riwayat kunjungan', 'patient-visits-pagination', 'Riwayat kunjungan tidak ditemukan. Periksa ejaan kata kunci.'],
    'jadwal kontrol' => ['/follow-ups', 'follow-up-search', 'Halaman jadwal kontrol', 'patient-follow-ups-pagination', 'Jadwal kontrol tidak ditemukan. Periksa ejaan kata kunci.'],
]);
