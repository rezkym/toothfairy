<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;

/**
 * MT-T10.4-02, D-242 butir 3b, D-222, P6, P9: Admin cabang di `admin/doctors` — aksi "Nonaktifkan/Aktifkan kembali di {cabang}" dengan
 * dialog dan galat penolakan jelas. [D-402] Isi daftar (hanya dokter dan cabang miliknya, tanpa "Tambah dokter", menu Dokter) dipindah
 * ke Feature `AdminDoctorPracticeTest`, Vitest `pages/admin/doctors.test.tsx` dan `app-sidebar*`.
 * Cek tampilan 390/768/1440 (design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh).
 */
function adminDoctorFixture(): array
{
    $clinic = Clinic::factory()->create();
    $a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Lintas']);
    $other = Doctor::factory()->create(['display_name' => 'drg. Hanya Beta']);
    $pairA = DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $a->id]);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $b->id]);
    DoctorBranch::factory()->create(['doctor_id' => $other->id, 'branch_id' => $b->id]);
    test()->actingAs(User::factory()->withCurrentConsent()->adminOf($a)->create());

    return [$a, $b, $doctor, $pairA];
}

it('P9, D-222: Admin menonaktifkan lalu mengaktifkan kembali praktik di cabangnya lewat dialog; galat penolakan tampil di dalam dialog', function () {
    [$a, , $doctor, $pairA] = adminDoctorFixture();
    PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $a->id, 'is_active' => true]);

    $page = visit('/admin/doctors')->resize(1440, 900)->refresh()
        ->click("@doctor-{$doctor->id}-menu")->click('Nonaktifkan di Cabang Alpha')
        ->assertSeeIn('[role="dialog"]', 'Nonaktifkan praktik drg. Lintas di Cabang Alpha?')
        ->assertSeeIn('[role="dialog"]', 'Anda tidak dapat mengoperasikan praktik ini sampai diaktifkan lagi.')
        ->press('@confirm-doctor-practice-button')
        ->assertSeeIn('@doctor-practice-error', 'masih memiliki jadwal rutin aktif');
    expect($pairA->refresh()->is_active)->toBeTrue();

    PracticeSchedule::query()->update(['is_active' => false]);
    $page->press('@confirm-doctor-practice-button')->assertSee('Praktik drg. Lintas di Cabang Alpha dinonaktifkan.')
        ->assertMissing('[role="dialog"]')->assertNoJavaScriptErrors();
    expect($pairA->refresh()->is_active)->toBeFalse();

    $page->click("@doctor-{$doctor->id}-menu")->click('Aktifkan kembali di Cabang Alpha')->press('@confirm-doctor-practice-button')
        ->assertSee('Praktik drg. Lintas di Cabang Alpha diaktifkan kembali.');
    expect($pairA->refresh()->is_active)->toBeTrue();
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Keterbacaan, reflow, dan target sentuh: admin/doctors Admin di 390/768/1440 tanpa scroll horizontal, dialog muat layar', function () {
    [, , $doctor] = adminDoctorFixture();
    $page = visit('/admin/doctors');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
        $page->click("@doctor-{$doctor->id}-menu")->click('Nonaktifkan di Cabang Alpha')->assertPresent('[role="dialog"]');
        $page->assertScript('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }', true);
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');
    }
});
