<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Superadmin membaca data medis tanpa kendali ubah (domains/06-clinical-records/spec.md §2; ui.md §2) [D-1010, D-1015]: satu alur
 * kunjungan lima tab lalu profil pasien tiga tab klinis. Hak, props, dan pencatatan dibuktikan
 * `tests/Feature/Access/SuperadminMedicalReadTest.php`; isi panel per keadaan di Vitest.
 */
beforeEach(fn () => Storage::fake('medical'));

/** Tombol simpan/unggah/ajukan/tambah, isian, dan switch yang dapat diubah di dalam `$scope`. */
function superadminEditControls(mixed $page, string $scope): array
{
    $selector = json_encode($scope, JSON_THROW_ON_ERROR);

    return $page->script(<<<JS
        () => [...document.querySelector({$selector}).querySelectorAll('button, a, textarea, input[type="file"], [role="switch"]:not([disabled])')]
            .filter((el) => el.matches('textarea, input, [role="switch"]') || /^(Simpan|Unggah|Ajukan|Tambah|Buat)/.test(el.textContent.trim()))
            .map((el) => el.dataset.test ?? el.textContent.trim())
        JS);
}

it('D-1010, D-1015: Superadmin membaca lima tab kunjungan dan tiga tab klinis pasien tanpa satu pun kendali simpan, unggah, ajukan, tambah, atau switch', function () {
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $doctor = $doctorUser->doctor()->sole();
    $doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Timur', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $patient = Patient::factory()->create(['name' => 'Budi Santoso', 'medical_record_number' => 'RM-2036-00001']);
    $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => '2036-11-10 03:00:00']);
    MedicalRecord::factory()->create(['visit_id' => $visit->id, 'diagnosis' => 'Karies gigi 16']);
    OdontogramEntry::factory()->create([
        'visit_id' => $visit->id, 'patient_id' => $patient->id, 'tooth_number' => 16, 'surface' => null,
        'tooth_condition_id' => ToothCondition::factory()->create(['label' => 'Karies contoh'])->id, 'recorded_by_user_id' => $doctorUser->id,
    ]);
    $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName('Rontgen panoramik')->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $doctorUser->id, 'visible_to_patient' => false])
        ->toMediaCollection(Visit::MEDICAL_FILES_COLLECTION);
    FollowUp::factory()->create(['visit_id' => $visit->id, 'note' => 'Kontrol tambalan', 'created_by_user_id' => $doctorUser->id]);
    test()->actingAs(User::factory()->withCurrentConsent()->create(['name' => 'Pemilik Klinik'])->assignRole('superadmin'));

    $page = visit("/staff/visits/{$visit->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('@medical-record-value-diagnosis', 'Karies gigi 16');
    expect(superadminEditControls($page, 'main'))->toBe([], 'Pemeriksaan');

    $page->click('[data-test="visit-tabs"] a:has-text("Odontogram")')
        ->assertAttributeContains('@tooth-16', 'aria-label', 'Karies contoh');
    expect(superadminEditControls($page, 'main'))->toBe([], 'Odontogram');

    $page->click('[data-test="visit-tabs"] a:has-text("Lampiran")')
        ->assertSeeIn('@medical-file-table', 'Rontgen panoramik')
        ->assertSeeIn('@medical-file-table', 'Unduh');
    expect(superadminEditControls($page, 'main'))->toBe([], 'Lampiran');

    $page->click('[data-test="visit-tabs"] a:has-text("Kontrol")')
        ->assertSeeIn('@visit-follow-ups-panel', 'Kontrol tambalan');
    expect(superadminEditControls($page, 'main'))->toBe([], 'Kontrol');

    $page->click('[data-test="visit-tabs"] a:has-text("Visibilitas")')
        ->assertSeeIn('@visibility-no-permission', 'Hanya dokter kunjungan atau asisten yang diberi izin yang dapat mengatur tampilan ini.')
        ->assertSeeIn('@visibility-status-diagnosis', 'Tersembunyi')
        ->assertMissing('@visibility-switch-diagnosis');
    expect(superadminEditControls($page, 'main'))->toBe([], 'Visibilitas');

    $profile = visit("/staff/patients/{$patient->id}?tab=visits")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('@patient-content', 'drg. Rina');
    expect(superadminEditControls($profile, '[data-test="patient-content"]'))->toBe([], 'Kunjungan pasien');

    $profile->click('[data-test="patient-tabs"] a:has-text("Lampiran")')
        ->assertSeeIn('@patient-content', 'Rontgen panoramik');
    expect(superadminEditControls($profile, '[data-test="patient-content"]'))->toBe([], 'Lampiran pasien');

    $profile->click('[data-test="patient-tabs"] a:has-text("Kontrol")')
        ->assertSeeIn('@patient-content', 'Kontrol tambalan')
        ->assertNoJavaScriptErrors();
    expect(superadminEditControls($profile, '[data-test="patient-content"]'))->toBe([], 'Kontrol pasien');
});
