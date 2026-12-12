<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;

/**
 * MT-T10.4-03, D-242 butir 3c, D-244 butir 2, P3: Admin cabang di `admin/users`. [D-402] Isi halaman (hanya dokter dan asisten
 * cabangnya, tanpa "Tambah pengguna", menu baris hanya Reset password dan Nonaktifkan, kalimat lingkup) dipindah ke Feature
 * `AdminBranchUserManagementTest`, Vitest `pages/admin/users.test.tsx`, `user-table.test.tsx`, `user-scope-note.test.tsx`;
 * menu Pengguna per peran ada di test menu gabungan. Cek tampilan 390/768/1440 (design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §1 dan §2, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh).
 */
function adminUserFixture(): void
{
    $clinic = Clinic::factory()->create();
    $a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Alpha']);
    $doctor->user->update(['name' => 'Rina Dokter']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $a->id]);
    $other = Doctor::factory()->create();
    $other->user->update(['name' => 'Budi Dokter Beta']);
    DoctorBranch::factory()->create(['doctor_id' => $other->id, 'branch_id' => $b->id]);
    $assistant = User::factory()->create(['name' => 'Sari Asisten']);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $a->id, 'assistant_user_id' => $assistant->id, 'status' => 'active']);
    User::factory()->create(['name' => 'Pasien Uji'])->assignRole('patient');
    test()->actingAs(User::factory()->withCurrentConsent()->adminOf($a)->create(['name' => 'Admin Alpha']));
}

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §1 dan §2, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: admin/users Admin di 390/768/1440 tanpa scroll horizontal', function () {
    adminUserFixture();
    $page = visit('/admin/users');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
