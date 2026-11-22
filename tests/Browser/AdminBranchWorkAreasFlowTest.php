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
 * MT-T10.3-02, D-242 butir 2, D-244 butir 3 dan P5/P6: alur Admin cabang di browser — menu kerja harian tampil, Antrean dan
 * Pasien terbuka, tab klinis tidak ada, peringatan toleransi lintas cabang; Admin tanpa cabang tidak melihat menu kerja.
 * Cek tampilan 390/768/1440 (design/03 §2, design/07 §5).
 */
const ADMIN_WORK_SIDEBAR = '[data-sidebar="sidebar"]';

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

it('D-242 (2): Admin cabang melihat menu kerja harian, membuka Antrean dan Pasien, dan tab klinis tidak ada', function () {
    [$branch, , $appointment] = adminWorkFixture();
    $admin = User::factory()->withCurrentConsent()->adminOf($branch)->create();
    test()->actingAs($admin);

    $page = visit('/staff/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
    foreach (['nav-approvals', 'nav-queue', 'nav-walk-in', 'nav-patients', 'nav-practice-schedules', 'nav-practice-reports'] as $id) {
        $page->assertPresent(ADMIN_WORK_SIDEBAR." [data-test=\"{$id}\"]");
    }
    // D-262 [lama: Sesi dan Dokter langsung tampil — diubah atas izin D-254 c]: Sesi anak Jadwal, Dokter anak Cabang;
    // anak muncul setelah induknya dibuka.
    $page->assertMissing(ADMIN_WORK_SIDEBAR.' [data-test="nav-doctor-assistants"]')
        ->assertMissing(ADMIN_WORK_SIDEBAR.' [data-test="nav-practice-sessions"]')
        ->assertMissing(ADMIN_WORK_SIDEBAR.' [data-test="nav-admin-doctors"]')
        // D-244 (2), MT-T10.4-01/02: Admin cabang punya Cabang dan Dokter (Administrasi).
        ->assertPresent(ADMIN_WORK_SIDEBAR.' [data-test="nav-admin-branches"]')
        ->click(ADMIN_WORK_SIDEBAR.' [data-test="nav-practice-schedules-toggle"]')
        ->click(ADMIN_WORK_SIDEBAR.' [data-test="nav-admin-branches-toggle"]')
        ->assertPresent(ADMIN_WORK_SIDEBAR.' [data-test="nav-practice-sessions"]')
        ->assertPresent(ADMIN_WORK_SIDEBAR.' [data-test="nav-admin-doctors"]');

    $page->click(ADMIN_WORK_SIDEBAR.' [data-test="nav-queue"]')->assertPathBeginsWith('/staff/queue')->assertNoJavaScriptErrors();
    visit(route('staff.patients.show', $appointment->patient, absolute: false))->resize(1440, 900)->assertSee('Pasien Alpha')
        ->assertMissing('[data-test="patient-tabs"]')->assertDontSee('Kunjungan')->assertDontSee('Lampiran')->assertDontSee('Kontrol')
        ->assertNoJavaScriptErrors();
});

it('D-244 (3): Admin tanpa cabang tidak melihat menu kerja harian', function () {
    $admin = User::factory()->withCurrentConsent()->adminOf()->create();
    test()->actingAs($admin);

    visit('/dashboard')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertMissing(ADMIN_WORK_SIDEBAR.' [data-test="nav-approvals"]')
        ->assertMissing(ADMIN_WORK_SIDEBAR.' [data-test="nav-queue"]')
        ->assertMissing(ADMIN_WORK_SIDEBAR.' [data-test="nav-patients"]')
        ->assertMissing(ADMIN_WORK_SIDEBAR.' [data-test="nav-practice-reports"]');
});

it('D-244 P5, P6, design/03 §2, design/07 §5: peringatan toleransi lintas cabang tanpa menyebut cabang lain, tanpa scroll horizontal di 390/768/1440', function () {
    [$branch, $doctor] = adminWorkFixture();
    $admin = User::factory()->withCurrentConsent()->adminOf($branch)->create();
    test()->actingAs($admin);

    $page = visit('/staff/schedules?tab=late-tolerance');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->assertSeeIn("@late-tolerance-{$doctor->id}", 'Toleransi keterlambatan berlaku di semua cabang tempat dokter ini praktik.')
            ->assertDontSee('Cabang Beta');
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->screenshot(filename: "mt-t10-3-02-tolerance-{$width}");
    }
    $page->resize(1440, 900);
    $page->script("() => document.getElementById('late_after_minutes_{$doctor->id}').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-242 (2): sidebar Admin cabang di 390/768/1440 tanpa scroll horizontal, tangkapan layar menu dan halaman pasien', function () {
    [$branch, , $appointment] = adminWorkFixture();
    test()->actingAs(User::factory()->withCurrentConsent()->adminOf($branch)->create());

    foreach ([390, 768, 1440] as $width) {
        $page = visit(route('staff.patients.show', $appointment->patient, absolute: false))->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->screenshot(filename: "mt-t10-3-02-patient-{$width}");
    }
    visit('/staff/dashboard')->resize(1440, 900)->screenshot(filename: 'mt-t10-3-02-sidebar-1440');
});
