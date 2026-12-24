<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PeriodontalMeasurement;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\ToothConditionSeeder;

/**
 * PK-40, domains/06-clinical-records/spec.md §4.18: layar yang memegang versi simpanan klinis. Aturan per layar sudah
 * dibuktikan Vitest; di sini hanya yang butuh server dan peramban sungguhan.
 */

/**
 * Dokter "drg. Rina" di Cabang Utama (WIB); kunjungan "Siti Aminah" 10 Nov 2036.
 *
 * @return array{0: User, 1: Visit}
 */
function versionVisitFixture(): array
{
    test()->seed(ToothConditionSeeder::class);
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $doctor = $doctorUser->doctor()->sole();
    $doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001']);
    $visit = Visit::factory()->create([
        'appointment_id' => Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id])->id,
        'started_at' => '2036-11-10 03:00:00',
    ]);

    return [$doctorUser, $visit];
}

/** Kedalaman poket tersimpan (aktif) per gigi. */
function storedPocketDepths(Visit $visit): array
{
    return PeriodontalMeasurement::query()->active()->where('visit_id', $visit->id)->orderBy('tooth_number')
        ->pluck('probing_depth_mm', 'tooth_number')->all();
}

it('PK-40, domains/07-odontogram/spec.md §4.5: gigi 17 dan 16 diisi cepat lalu langsung pindah halaman dari menu — keduanya tersimpan dan pengguna tidak ditarik kembali', function () {
    [$doctorUser, $visit] = versionVisitFixture();
    test()->actingAs($doctorUser);

    $panel = '[data-test="periodontal-probing"]';
    $page = visit("/staff/visits/{$visit->id}?tab=odontogram")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('label:has-text("Pemeriksaan Periodontal")')
        ->assertSeeIn($panel.' h3', 'Gigi 18')
        ->click('@probing-next')
        ->assertSeeIn($panel.' h3', 'Gigi 17')
        ->click($panel.' button:text-is("3")')
        ->click('@probing-next')
        ->assertSeeIn($panel.' h3', 'Gigi 16')
        ->click($panel.' button:text-is("4")')
        ->click('[data-slot="sidebar"] a:has-text("Pasien")');

    // Menunggu kedua kiriman selesai: entri resource baru muncul sesudah jawaban diterima.
    $page->assertScript('performance.getEntriesByType("resource").filter((entry) => entry.name.includes("/periodontal/")).length', 2)
        ->assertScript('window.location.pathname', '/staff/patients')
        ->assertMissing('@visit-tabs')
        // Penjaga makna test: kiriman gigi 16 memang berangkat sesudah halaman lain diminta.
        ->assertScript('(() => { const at = (part) => performance.getEntriesByType("resource").find((entry) => entry.name.includes(part)).startTime; return at("/periodontal/16") > at("/staff/patients"); })()')
        ->assertNoJavaScriptErrors();

    expect(storedPocketDepths($visit))->toBe([16 => 4, 17 => 3]);
});
