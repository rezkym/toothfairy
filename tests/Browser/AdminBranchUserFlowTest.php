<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;

/**
 * MT-T10.4-03, D-242 butir 3c, D-244 butir 2, P3: Admin cabang di `admin/users` — hanya dokter dan asisten cabangnya, tanpa tombol
 * "Tambah pengguna", menu baris hanya Reset password dan Nonaktifkan, kalimat lingkup, menu Pengguna tampil. Cek tampilan
 * 390/768/1440 (design/03 §6, design/04 §8, design/07 §5).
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

it('D-242 (3c), P3: Admin melihat hanya dokter dan asisten cabangnya, tanpa Tambah pengguna; menu baris hanya reset dan status', function () {
    adminUserFixture();

    $page = visit('/admin/users')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSee('Menampilkan akun dokter dan asisten di cabang Anda.')
        ->assertSee('Rina Dokter')->assertSee('Sari Asisten')
        ->assertDontSee('Budi Dokter Beta')->assertDontSee('Pasien Uji')
        ->assertMissing('[data-test="add-user-button"]')
        ->assertPresent('[data-sidebar="sidebar"] [data-test="nav-admin-users"]');
    $userId = User::query()->where('name', 'Rina Dokter')->value('id');
    $page->click("@user-{$userId}-menu")->assertSee('Reset password')->assertSee('Nonaktifkan')
        ->assertDontSee('Ubah role dan izin')->assertDontSee('Ganti nomor HP');
});

it('NFR-01, design/03 §6, design/04 §8, design/07 §5: admin/users Admin di 390/768/1440 tanpa scroll horizontal, tangkapan layar', function () {
    adminUserFixture();
    $page = visit('/admin/users');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->screenshot(filename: "mt-t10-4-03-users-{$width}");
    }
});
