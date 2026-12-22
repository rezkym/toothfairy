<?php

use App\Models\Branch;
use App\Models\BranchOpeningHour;
use App\Models\BranchSessionQuota;
use App\Models\Clinic;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use Carbon\CarbonImmutable;

require_once __DIR__.'/DateFieldHelpers.php';

/**
 * PK-65b, D-761, D-765 (design/04-components/01-buttons-forms.md §9; pola K1 di 06-testing-pola-browser.md): isian tanggal berkalender `DateField`
 * di formulir yang dibuka dari halaman nyata, di 390/768/1440 tanpa scroll horizontal. Per isian: tinggi tombol 44 px di ponsel dan 40 px mulai tablet,
 * kalender terbuka penuh di dalam layar dan tidak terpotong, sel hari 44 px di ponsel, Esc menutup hanya kalender dan fokus kembali ke tombol tanggal
 * (sheet/dialog tetap terbuka). Isi dan nilai terkirim tiap formulir dibuktikan Vitest dan Browser alur masing-masing; di sini bentuk dan perilaku bersama.
 */
const FDF_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

const FDF_NO_HORIZONTAL_SCROLL = '() => document.documentElement.scrollWidth > window.innerWidth';

/** Kalender terbuka penuh di dalam layar (tidak terpotong tepi kiri, kanan, atas, maupun bawah). */
const FDF_POPOVER_INSIDE = '() => { const r = document.querySelector(\'[data-slot="popover-content"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth && r.top >= 0 && r.bottom <= window.innerHeight; }';

/** Sel hari terkecil di kalender yang terbuka, sisi terpendek dalam px (dibulatkan ke bawah). */
const FDF_SMALLEST_DAY = '() => Math.floor(Math.min(...[...document.querySelectorAll(\'[data-slot="popover-content"] td[data-day] button\')].map((b) => { const r = b.getBoundingClientRect(); return Math.min(r.width, r.height); })))';

function fdfButtonHeight(string $selector): string
{
    return "() => Math.round(document.querySelector('{$selector}').getBoundingClientRect().height)";
}

/**
 * Bukti bersama satu isian tanggal di satu lebar: tombol setinggi kontrol, kalender di dalam layar dengan sel hari cukup besar, Esc hanya menutup
 * kalender dan mengembalikan fokus ke tombol, kontainer (sheet/dialog) masih terbuka, tanpa scroll horizontal.
 */
function fdfAssertDateField(mixed $page, string $button, int $width, string $container): void
{
    $id = ltrim($button, '#');
    $control = $width < 768 ? 44 : 40;

    expect($page->script(fdfButtonHeight($button)))->toBeGreaterThanOrEqual($control, "lebar {$width} tinggi tombol {$id}");

    $page->click($button)->assertScript(DATE_FIELD_POPOVER_READY, true);
    expect($page->script(FDF_POPOVER_INSIDE))->toBeTrue("lebar {$width} kalender {$id} di dalam layar")
        ->and($page->script(FDF_NO_HORIZONTAL_SCROLL))->toBeFalse("lebar {$width} {$id} dengan kalender terbuka tanpa scroll horizontal");
    if ($width < 768) {
        expect($page->script(FDF_SMALLEST_DAY))->toBeGreaterThanOrEqual(44, "lebar {$width} sel hari {$id}");
    }

    $page->keys(DATE_FIELD_POPOVER, ['Escape'])->assertScript(DATE_FIELD_POPOVER_CLOSED, true)
        ->assertPresent($container)
        ->assertScript('document.activeElement.id', $id);
}

it('PK-65b, D-761: sheet "Tambah pengecualian" jadwal — isian Tanggal berkalender muat di 390/768/1440; Esc menutup hanya kalender', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    BranchSessionQuota::factory()->create(['branch_id' => $branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    $page = visit('/staff/schedules?tab=exceptions');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click('@add-exception-button')->assertScript(FDF_SETTLED);
        $page->assertSeeIn('#date', 'Pilih tanggal');
        fdfAssertDateField($page, '#date', $width, '[role="dialog"]');
        expect($page->script(FDF_NO_HORIZONTAL_SCROLL))->toBeFalse("lebar {$width} sheet tanpa scroll horizontal");
    }
});

it('PK-65b, D-761: dialog pengecualian jam buka — isian Tanggal berkalender dan dua isian jam muat di 390/768/1440; Esc menutup hanya kalender', function () {
    $clinic = Clinic::factory()->create();
    $branch = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'timezone' => 'Asia/Makassar']);
    foreach ([1, 2, 3, 4, 5] as $day) {
        BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => $day, 'opens_at' => '08:00', 'closes_at' => '16:00']);
    }
    test()->actingAs(User::factory()->withCurrentConsent()->create()->assignRole('superadmin'));
    $dialog = '[data-test="opening-exception-dialog"]';

    $page = visit('/admin/branches');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click("@branch-{$branch->id}-menu")->click("@opening-hours-branch-{$branch->id}")->assertScript(FDF_SETTLED)
            ->click('@add-opening-exception-button')->assertPresent($dialog);
        $page->assertScript('() => { const dialog = document.querySelector(\'[data-test="opening-exception-dialog"]\'); return dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }', true);
        fdfAssertDateField($page, '#date', $width, $dialog);
        expect($page->script(FDF_NO_HORIZONTAL_SCROLL))->toBeFalse("lebar {$width} dialog tanpa scroll horizontal");
    }
});

it('PK-65b, D-761: sheet "Beri delegasi" — "Berlaku sampai" berisi isian tanggal berkalender dan isian jam sejajar, muat di 390/768/1440', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    test()->actingAs($owner);

    $page = visit('/staff/delegations');
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click('@grant-delegation-button')->assertScript(FDF_SETTLED);
        $page->assertSeeIn('#valid_until', 'Pilih tanggal')->assertAttribute('#valid_until-time', 'inputmode', 'numeric');
        expect($page->script(fdfButtonHeight('#valid_until-time')))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width} tinggi isian jam");
        fdfAssertDateField($page, '#valid_until', $width, '[role="dialog"]');
        expect($page->script(FDF_NO_HORIZONTAL_SCROLL))->toBeFalse("lebar {$width} sheet tanpa scroll horizontal");
    }
});

it('PK-65b, D-761, D-765: walk-in — "Tanggal lahir (opsional)" memilih tahun 1958 lewat "Pilih tahun" dan tombol menampilkannya (nilai terkirim dibuktikan Vitest dan StaffWalkInCreateTest); muat di 390/768/1440', function () {
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $doctorUser->doctor->update(['display_name' => 'drg. Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctorUser->doctor->id, 'branch_id' => $branch->id]);
    $staff = User::factory()->assistantOf($doctorUser->doctor, $branch)->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    test()->actingAs($staff);
    $date = CarbonImmutable::now('Asia/Jakarta')->addDay()->format('Y-m-d');

    $page = visit("/staff/walk-in/create?date={$date}");
    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
            ->click('@walk-in-new-patient')->click('[role="menuitem"]:has-text("Pasien tanpa akun")')
            ->assertSeeIn('#walk-in-birth-date', 'Pilih tanggal')
            ->assertSeeIn('label[for="walk-in-birth-date"]', 'Tanggal lahir (opsional)');
        fdfAssertDateField($page, '#walk-in-birth-date', $width, '#walk-in-name');

        pickDate($page, '#walk-in-birth-date', '1958-12-14');
        $page->assertSeeIn('#walk-in-birth-date', '14 Des 1958');
        expect($page->script(FDF_NO_HORIZONTAL_SCROLL))->toBeFalse("lebar {$width} halaman tanpa scroll horizontal");
    }
});

it('D-924, D-761: sheet "Beri delegasi" — memilih 1 Januari 2037 dari 22 Desember 2036 (lintas tahun, di bawah batas max 30 hari) tersimpan tepat', function () {
    // Pemilih tanggal berpindah bulan lewat tombol bulan, bukan keyboard, karena keyboard kalender tidak memindahkan fokus ke hari di luar `max`
    // (06-testing-pola-browser.md §Jam beku dan sesi). Jam server dan jam peramban dibekukan di tanggal yang sama.
    $now = CarbonImmutable::parse('2036-12-22 03:00:00', 'UTC');
    test()->travelTo($now);
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    test()->actingAs($owner);

    $page = visit('/staff/delegations')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
    freezeBrowserDate($page, $now);
    $page->click('@grant-delegation-button')->assertScript(FDF_SETTLED)
        ->click('@field-option-diagnosis');
    pickDate($page, '#valid_until', '2037-01-01');
    $page->assertSeeIn('#valid_until', '1 Jan 2037')
        ->fill('#valid_until-time', '14:30')
        ->press('@save-delegation-button')
        ->assertSee('Delegasi edit untuk Sari Asisten berhasil diberikan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(MedicalEditDelegation::query()->sole()->valid_until->equalTo(CarbonImmutable::parse('2037-01-01 14:30', 'Asia/Makassar')))->toBeTrue();
});
