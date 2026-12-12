<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\SystemSetting;
use App\Models\User;

/**
 * MT-T10.3-02, D-242 butir 2, D-244 butir 3 dan P5/P6: alur Admin cabang di browser — peringatan toleransi lintas cabang dan
 * tata letak halaman pasien. [D-402] Menu kerja harian (ada/tidak ada, Admin tanpa cabang) dan tab klinis tersembunyi dipindah ke
 * Vitest (`app-sidebar*`, `patient-tabs`) dan Feature (`AdminBranchWorkAreasTest`, `AdminWithoutBranchGateTest`).
 * Cek tampilan 390/768/1440 (design/03-layout-navigation.md §2, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh).
 */
function adminWorkFixture(): array
{
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $branch = Branch::factory()->create(['name' => 'Cabang Alpha']);
    $other = Branch::factory()->create(['name' => 'Cabang Beta']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Alpha']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $other->id]);
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => now('UTC')->subMinutes(15), 'ends_at' => now('UTC')->addMinutes(15),
    ]);
    $appointment = Appointment::factory()->registered()->for(Patient::factory()->state(['name' => 'Pasien Alpha']))
        ->create(['appointment_session_id' => $session->id]);

    return [$branch, $doctor, $appointment];
}

it('D-244 P5, P6, design/03-layout-navigation.md §2, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: peringatan toleransi lintas cabang tanpa menyebut cabang lain, tanpa scroll horizontal di 390/768/1440', function () {
    [$branch, $doctor] = adminWorkFixture();
    $admin = User::factory()->withCurrentConsent()->adminOf($branch)->create();
    test()->actingAs($admin);

    $page = visit('/staff/schedules?tab=late-tolerance');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@late-tolerance-{$doctor->id}", 'Toleransi keterlambatan berlaku di semua cabang tempat dokter ini praktik.')
            ->assertDontSee('Cabang Beta');
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
    $page->resize(1440, 900);
    $page->script("() => document.getElementById('late_after_minutes_{$doctor->id}').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-242 (2): halaman pasien Admin cabang di 390/768/1440 tanpa scroll horizontal', function () {
    [$branch, , $appointment] = adminWorkFixture();
    test()->actingAs(User::factory()->withCurrentConsent()->adminOf($branch)->create());

    $page = visit(route('staff.patients.show', $appointment->patient, absolute: false));

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
