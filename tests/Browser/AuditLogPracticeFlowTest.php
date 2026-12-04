<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;

/**
 * MT-T11.8-02, D-250 butir 3, D-219, D-218: dokter dan asisten membuka "Audit log" dari sidebar, melihat kalimat lingkup dan baris
 * praktiknya sendiri (tidak praktik dokter lain); dokter melihat catatan medis hanya sebagai nama field tanpa isi klinis, asisten
 * tidak pernah. Cek 390/768/1440 tanpa scroll horizontal, fokus keyboard pada menu dan filter (design/03 §6, design/07 §5).
 */
function practiceAuditFixture(string $role): Doctor
{
    $clinic = Clinic::factory()->create();
    $alpha = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $mine = Doctor::factory()->create(['display_name' => 'drg. Saya', 'user_id' => User::factory()->withCurrentConsent()->create()->id]);
    $other = Doctor::factory()->create(['display_name' => 'drg. Lain']);
    foreach ([$mine, $other] as $doctor) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $alpha->id]);
    }
    $causer = User::factory()->create(['name' => 'Pelaku Uji'])->assignRole('superadmin');
    $session = AppointmentSession::factory()->create(['doctor_id' => $mine->id, 'branch_id' => $alpha->id]);
    $otherSession = AppointmentSession::factory()->create(['doctor_id' => $other->id, 'branch_id' => $alpha->id]);
    $visit = Visit::factory()->create(['appointment_id' => Appointment::factory()->create(['appointment_session_id' => $session->id])->id]);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    activity('schedules')->causedBy($causer)->performedOn($session)->withProperties(['doctor_id' => $mine->id, 'branch_id' => $alpha->id])->log('create_manual_session');
    activity('schedules')->causedBy($causer)->performedOn($otherSession)->withProperties(['doctor_id' => $other->id, 'branch_id' => $alpha->id])->log('create_manual_session');
    activity('medical-records')->causedBy($causer)->performedOn($record)->withProperties(['old' => ['diagnosis' => 'RAHASIA-LAMA'], 'new' => ['diagnosis' => 'RAHASIA-BARU'], 'version' => 2, 'method' => 'direct'])->log('save_medical_record');
    activity('auth')->causedBy($causer)->withProperties(['user_id' => 1, 'result' => 'success'])->log('login');

    test()->actingAs($role === 'doctor' ? $mine->user : User::factory()->withCurrentConsent()->assistantOf($mine, $alpha)->create());

    return $mine;
}

it('D-250 (3), D-288: dokter membuka Audit log dari sidebar, melihat kalimat lingkup, praktiknya sendiri, dan catatan medis tanpa isi klinis', function () {
    practiceAuditFixture('doctor');

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->assertPresent('[data-sidebar="sidebar"] [data-test="nav-admin-audit-log"]')
        ->click('[data-test="nav-admin-audit-log"]')
        ->assertPathIs('/admin/audit-log')->assertNoJavaScriptErrors()
        ->assertSee('Menampilkan riwayat perubahan praktik Anda, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis.')
        // D-288: teks jumlah dihapus; jumlah tetap terbaca di rentang baris bawah (D-291).
        ->assertSeeIn('[data-test="audit-log-pagination"] [data-slot="pagination-range"]', '1–2 dari 2')
        ->assertSee('Rekam medis')
        ->assertDontSee('RAHASIA')->assertDontSee('Pengaturan sistem');
});

it('D-250 (3), D-288: asisten membuka Audit log dari sidebar, melihat kalimat lingkup dan hanya catatan operasional praktik dokter yang ia bantu', function () {
    practiceAuditFixture('assistant');

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->assertPresent('[data-sidebar="sidebar"] [data-test="nav-admin-audit-log"]')
        ->click('[data-test="nav-admin-audit-log"]')
        ->assertPathIs('/admin/audit-log')->assertNoJavaScriptErrors()
        ->assertSee('Menampilkan riwayat perubahan praktik dokter yang Anda bantu.')
        ->assertSeeIn('[data-test="audit-log-pagination"] [data-slot="pagination-range"]', '1–1 dari 1')
        ->assertDontSee('Rekam medis')->assertDontSee('RAHASIA');
});

it('NFR-01, design/03 §6, design/07 §5: Audit log dokter dan asisten di 390/768/1440 tanpa scroll horizontal; fokus keyboard ke menu dan filter; tangkapan layar', function (string $role) {
    practiceAuditFixture($role);
    $page = visit('/admin/audit-log');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->screenshot(filename: "mt-t11-8-02-{$role}-audit-{$width}");
    }

    $page->resize(1440, 900)->refresh()->assertPresent('[data-test="nav-admin-audit-log"]');
    // Menu panjang menggulir di dalam sidebar: setelah digulir ke bawah, "Audit log" harus terlihat penuh di area menu.
    $page->script('() => { document.querySelector(\'[data-sidebar="content"]\').scrollTop = 10000; }');
    $page->assertScript('() => { const item = document.querySelector(\'[data-test="nav-admin-audit-log"]\').getBoundingClientRect(); const area = document.querySelector(\'[data-sidebar="content"]\').getBoundingClientRect(); return item.top >= area.top && item.bottom <= area.bottom; }', true);
    $page->screenshot(filename: "mt-t11-8-02-{$role}-sidebar-1440");
    expect($page->script('() => { const el = document.querySelector(\'[data-test="nav-admin-audit-log"]\'); el.focus(); return document.activeElement === el; }'))->toBeTrue();
    expect($page->script('() => { const el = document.querySelector(\'[data-test="audit-log-filters"] select, [data-test="audit-log-filters"] button, [data-test="audit-log-filters"] input\'); if (!el) return false; el.focus(); return document.activeElement === el; }'))->toBeTrue();
})->with(['dokter' => ['doctor'], 'asisten' => ['assistant']]);
