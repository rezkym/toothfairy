<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;

/**
 * MT-T11.10-05 (D-251 butir 7, D-238 butir 3, D-245; DESIGN.md aturan 10): sesudah `CONTROL_SIZE` yang berlebihan dihapus,
 * kolom isian dan tombol ukuran bawaan (`ui/input`, `ui/button`) di halaman utama tetap 44px di 390px dan 40px di ≥768px,
 * tanpa scroll horizontal. Masuk/Daftar dan filter admin/users sudah dibuktikan `TouchTargetSizeTest`.
 */
const CONTROL_HEIGHTS = <<<'JS'
() => {
    const visible = (e) => e.offsetParent !== null && e.getBoundingClientRect().width > 0;
    const inputs = [...document.querySelectorAll('[data-slot="input"]')].filter(visible);
    const buttons = [...document.querySelectorAll('[data-slot="button"]')].filter(visible)
        .filter((e) => !/(^|\s)(h-8|size-\d+)(\s|$)/.test(e.className) && !e.className.includes('h-8'));
    return { inputs: inputs.map((e) => e.offsetHeight), buttons: buttons.map((e) => e.offsetHeight) };
}
JS;

function assertControlHeights(mixed $page, int $width, string $label): void
{
    $expected = $width < 768 ? 44 : 40;
    $heights = $page->script(CONTROL_HEIGHTS);

    expect(count($heights['inputs']) + count($heights['buttons']))->toBeGreaterThan(0, "{$label} {$width}");
    foreach (array_merge($heights['inputs'], $heights['buttons']) as $height) {
        expect($height)->toBe($expected, "{$label} lebar {$width}");
    }
    expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("{$label} lebar {$width}");
}

/**
 * Dokter berpraktik di satu cabang, login sebagai dokter itu. Sejak D-266 dokter tidak membuka walk-in, jadi `$asAssistant`
 * login sebagai asisten dokter yang sama.
 */
function controlSizeStaff(bool $asAssistant = false): User
{
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    $staff = $asAssistant ? User::factory()->assistantOf($doctor->doctor, $branch)->withCurrentConsent()->create() : $doctor;
    test()->actingAs($staff);

    return $staff;
}

it('D-251 butir 7, D-265, D-266: halaman petugas (pasien, walk-in oleh asisten, persetujuan) — Input dan Button bawaan 44/40', function (string $path, string $name, bool $asAssistant) {
    controlSizeStaff($asAssistant);

    foreach ([390, 768, 1440] as $width) {
        $page = visit($path)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        assertControlHeights($page, $width, $path);
        $page->screenshot(filename: "m11105-{$name}-{$width}");
    }
})->with([['/staff/patients', 'pasien', false], ['/staff/walk-in/create', 'walkin', true], ['/staff/approvals', 'persetujuan', false]]);

it('D-251 butir 7: booking pasien — Input dan Button bawaan 44/40', function () {
    $this->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create());

    foreach ([390, 768, 1440] as $width) {
        $page = visit('/booking')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        assertControlHeights($page, $width, 'booking');
        $page->screenshot(filename: "m11105-booking-{$width}");
    }
});

it('D-251 butir 7: admin/users, form sheet "Tambah pengguna", dan Audit log — Input dan Button bawaan 44/40', function () {
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin);
    activity('auth')->causedBy($superadmin)->withProperties(['result' => 'success'])->log('login');

    foreach ([390, 768, 1440] as $width) {
        $page = visit('/admin/users')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        assertControlHeights($page, $width, 'admin/users');
        $page->screenshot(filename: "m11105-admin-users-{$width}");

        $page->click('@add-user-button')->assertPresent('[role="dialog"]')->wait(0.5);
        assertControlHeights($page, $width, 'form sheet');
        $page->screenshot(filename: "m11105-form-sheet-{$width}");
        $page->keys('[role="dialog"]', ['Escape'])->assertMissing('[role="dialog"]');

        $audit = visit('/admin/audit-log')->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('[data-test="audit-log-table"] tbody tr');
        assertControlHeights($audit, $width, 'audit log');
        $audit->screenshot(filename: "m11105-audit-log-{$width}");
    }
});
