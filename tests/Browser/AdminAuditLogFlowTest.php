<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;

/**
 * MT-T10.4-04, D-242 butir 3d, D-244 butir 5 + P7: Admin cabang di `admin/audit-log`. [D-402] Isi halaman (hanya catatan cabangnya,
 * tanpa medical-*, kalimat penjelas lingkup, pilihan jenis log) dipindah ke Feature `AuditLogBranchScopeTest`, Vitest
 * `audit-log-scope-note`/`audit-log-table`; menu Audit log per peran ada di test menu gabungan.
 * Cek tampilan 390/768/1440 (design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §1 dan §2, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh).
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

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §1 dan §2, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: audit log Admin di 390/768/1440 tanpa scroll horizontal', function () {
    adminAuditFixture();
    $page = visit('/admin/audit-log');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
