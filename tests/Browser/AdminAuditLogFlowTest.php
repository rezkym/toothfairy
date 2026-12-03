<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/**
 * MT-T10.4-04, D-242 butir 3d, D-244 butir 5 + P7: Admin cabang di `admin/audit-log` — hanya catatan cabangnya, tanpa catatan
 * cabang lain, tanpa medical-*, kalimat penjelas lingkup, pilihan jenis log hanya jenis operasional, menu Audit log tampil.
 * Cek tampilan 390/768/1440 (design/03 §6, design/04 §8, design/07 §5).
 */
function adminAuditFixture(): array
{
    $clinic = Clinic::factory()->create();
    $a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $doctorA = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctorA->id, 'branch_id' => $a->id]);
    $causer = User::factory()->create(['name' => 'Pelaku Uji'])->assignRole('superadmin');
    activity('branches')->causedBy($causer)->performedOn($a)->withProperties(['branch_id' => $a->id, 'before' => ['name' => 'Lama'], 'after' => ['name' => 'Alpha Baru']])->log('update_branch');
    activity('branches')->causedBy($causer)->performedOn($b)->withProperties(['branch_id' => $b->id, 'before' => ['name' => 'Lama B'], 'after' => ['name' => 'Beta Baru']])->log('update_branch');
    activity('schedules')->causedBy($causer)->withProperties(['branch_id' => $a->id, 'doctor_id' => $doctorA->id])->log('create_manual_session');
    activity('medical-records')->causedBy($causer)->withProperties(['branch_id' => $a->id])->log('save_medical_record');
    test()->actingAs(User::factory()->withCurrentConsent()->adminOf($a)->create());

    return [$a, $b];
}

it('D-242 (3d), P7, D-288: Admin melihat hanya catatan cabangnya dengan kalimat penjelas; menu Audit log tampil; pilihan jenis tanpa medis', function () {
    adminAuditFixture();

    visit('/admin/audit-log')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSee('Menampilkan catatan yang berkaitan dengan cabang Anda.')
        // D-288: teks "2 catatan" dihapus; jumlah tetap terbaca di rentang baris bawah (D-291).
        ->assertSeeIn('[data-test="audit-log-pagination"] [data-slot="pagination-range"]', '1–2 dari 2')
        ->assertDontSee('Rekam medis')
        ->assertPresent('[data-sidebar="sidebar"] [data-test="nav-admin-audit-log"]');
    expect(Activity::query()->count())->toBe(4);
});

it('NFR-01, design/03 §6, design/04 §8, design/07 §5: audit log Admin di 390/768/1440 tanpa scroll horizontal, tangkapan layar', function () {
    adminAuditFixture();
    $page = visit('/admin/audit-log');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->screenshot(filename: "mt-t10-4-04-audit-{$width}");
    }
});
